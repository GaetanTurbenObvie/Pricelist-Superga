<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Autorise uniquement les identités du tenant configuré, membres d’au moins un groupe PriceList (voir Rights).
 * Chaque groupe dont le compte est membre donne le rôle correspondant.
 * Cette classe attend des revendications déjà vérifiées cryptographiquement par EntraOidc.
 */
class EntraAccess
{
    /** @param array<string, string> $groups rôle => ID d’objet du groupe */
    public function __construct(
        #[Autowire(env: 'ENTRA_TENANT_ID')] private string $tenantId,
        #[Autowire(param: 'app.entra_groups')] private array $groups,
    ) {
    }

    /** Rôles donnés par les groupes du jeton ; un ID de groupe vide ne donne jamais rien. */
    public function roles(array $claimedGroups): array
    {
        $roles = [];
        foreach ($this->groups as $role => $groupId) {
            if ('' !== $groupId && \in_array($groupId, $claimedGroups, true)) {
                $roles[] = $role;
            }
        }

        return $roles;
    }

    public function userFromVerifiedClaims(object $claims): EntraUser
    {
        // Refus par défaut, notamment si Microsoft omet groups en cas de dépassement ; aucun repli permissif.
        $roles = '' !== $this->tenantId && \is_array($claims->groups ?? null) ? $this->roles($claims->groups) : [];
        if ([] === $roles
            || ($claims->tid ?? null) !== $this->tenantId
            || !\is_string($claims->oid ?? null) || '' === $claims->oid
            || !\is_int($claims->exp ?? null) || $claims->exp <= time()) {
            throw new CustomUserMessageAuthenticationException('Votre compte ne dispose pas de l’accès à cette application. Contactez votre administrateur.');
        }

        return new EntraUser($this->tenantId.':'.$claims->oid, $claims->exp, $roles);
    }
}
