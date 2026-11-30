<?php

namespace App\Security;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Journalise la cause précise d’un échec de connexion Microsoft pour l’administrateur.
 * L’utilisateur ne voit qu’un message neutre ; le journal indique la cause probable et l’action à mener.
 * Aucun secret ni jeton n’est écrit : seulement l’étape, le message technique et une piste de résolution.
 *
 * En production (Monolog fingers_crossed, niveau error), seules les erreurs sont écrites :
 * un refus normal (compte hors groupe) reste au niveau info et n’encombre pas le journal.
 */
final class EntraDiagnostic
{
    public function __construct(
        private LoggerInterface $logger,
        #[Autowire(env: 'ENTRA_TENANT_ID')] private string $tenantId,
        #[Autowire(param: 'app.entra_groups')] private array $groups,
    ) {
    }

    /** Échec technique : configuration, réseau, certificat ou échange avec Microsoft. */
    public function technicalFailure(string $step, \Throwable $exception): void
    {
        $this->logger->error('Connexion Microsoft impossible ({step}) : {hint}', [
            'step' => $step,
            'hint' => self::hint($exception),
            'exception_class' => $exception::class,
            'exception_message' => $exception->getMessage(),
            'previous_message' => $exception->getPrevious()?->getMessage(),
        ]);
    }

    /** Refus d’accès après un retour Microsoft valide : distingue un réglage manquant d’un refus normal. */
    public function accessRefused(object $claims): void
    {
        [$level, $reason] = match (true) {
            '' === $this->tenantId || [] === array_filter($this->groups) => ['error', 'ENTRA_TENANT_ID ou toutes les variables ENTRA_GROUP_* sont vides dans la configuration.'],
            ($claims->tid ?? null) !== $this->tenantId => ['error', 'Le compte appartient à un autre annuaire que ENTRA_TENANT_ID : vérifier l’ID de l’annuaire (locataire).'],
            !\is_array($claims->groups ?? null) => ['error', 'Microsoft n’a envoyé aucune liste de groupes : ajouter la revendication « groups » (Configuration du jeton > Groupes de sécurité > ID de groupe), ou l’utilisateur appartient à trop de groupes.'],
            [] === array_intersect(array_filter($this->groups), $claims->groups) => ['info', 'Compte membre d’aucun groupe PriceList (refus normal). S’il devait avoir accès : l’ajouter à un groupe, ou vérifier que les variables ENTRA_GROUP_* contiennent bien les ID d’objet des groupes.'],
            default => ['warning', 'Jeton incomplet ou expiré : redemander la connexion.'],
        };
        $this->logger->log($level, 'Accès refusé à la connexion Microsoft : {reason}', ['reason' => $reason, 'groups_received' => \is_array($claims->groups ?? null) ? \count($claims->groups) : null]);
    }

    /** Piste de résolution lisible à partir du message technique. */
    public static function hint(\Throwable $exception): string
    {
        $message = $exception->getMessage().' '.($exception->getPrevious()?->getMessage() ?? '');

        return match (true) {
            (bool) preg_match('/SSL certificate|local issuer|\(60\)|\(77\)/i', $message) => 'certificat de Microsoft non vérifié par PHP. Renseigner ENTRA_CA_FILE avec le chemin complet d’un fichier de certificats (cacert.pem), ou curl.cainfo dans php.ini (voir la notice, rubrique certificats).',
            str_contains($message, 'doit être configurée') => 'variables ENTRA_* manquantes, ou ENTRA_TENANT_ID qui n’est pas l’ID de l’annuaire (format 00000000-0000-0000-0000-000000000000).',
            str_contains($message, 'adresse de retour') => 'ENTRA_REDIRECT_URI invalide : elle doit être une adresse complète, identique à l’URI de redirection déclarée dans Entra.',
            (bool) preg_match('/AADSTS7000215|AADSTS7000222|invalid_client/i', $message) => 'secret client invalide ou expiré : vérifier ENTRA_CLIENT_SECRET (la Valeur du secret, pas son ID) et sa date d’expiration.',
            (bool) preg_match('/AADSTS700016|unauthorized_client/i', $message) => 'application introuvable dans cet annuaire : vérifier ENTRA_CLIENT_ID et ENTRA_TENANT_ID.',
            (bool) preg_match('/Could not resolve|timed out|Connection refused|\((6|7|28|35)\)/i', $message) => 'Microsoft injoignable depuis le serveur : vérifier DNS, pare-feu, proxy et sortie HTTPS vers login.microsoftonline.com.',
            str_contains($message, 'Invalid OIDC callback') => 'retour de connexion non reconnu (session expirée, cookies bloqués ou page de connexion restée ouverte trop longtemps) : recommencer la connexion.',
            default => 'cause non identifiée, voir le message technique ci-dessous.',
        };
    }
}
