<?php

namespace App\Security;

use Jumbojett\OpenIDConnectClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Adapte le client OpenID Connect à la requête et à la session Symfony.
 * Le client valide le jeton ; EntraAccess vérifie ensuite l’autorisation métier.
 * Les jetons et le secret client ne doivent jamais être journalisés.
 */
class EntraOidc
{
    public function __construct(
        #[Autowire(env: 'ENTRA_TENANT_ID')] private string $tenantId,
        #[Autowire(env: 'ENTRA_CLIENT_ID')] private string $clientId,
        #[Autowire(env: 'ENTRA_CLIENT_SECRET')] private string $clientSecret,
        #[Autowire(env: 'ENTRA_REDIRECT_URI')] private string $redirectUri,
        #[Autowire(env: 'default::ENTRA_CA_FILE')] private ?string $caFile = null,
    ) {
    }

    public function redirectOrigin(): string
    {
        $parts = parse_url($this->redirectUri);
        if (false === filter_var($this->redirectUri, FILTER_VALIDATE_URL) || false === $parts
            || !\in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \RuntimeException('L’adresse de retour Microsoft est invalide.');
        }

        return Request::create($this->redirectUri)->getSchemeAndHttpHost();
    }

    /**
     * @return object|string URL de redirection au départ, revendications validées au retour Microsoft
     *
     * @throws \RuntimeException Si la configuration ou le retour de connexion est invalide
     * @throws \Jumbojett\OpenIDConnectClientException Si l’échange OIDC ou la validation échoue
     */
    public function authenticate(Request $request): object|string
    {
        if (!preg_match('/^[0-9a-f-]{36}$/i', $this->tenantId) || '' === $this->clientId || '' === $this->clientSecret || '' === $this->redirectUri) {
            throw new \RuntimeException('La connexion Microsoft Entra ID doit être configurée.');
        }

        // Remplacer les redirections et sessions natives de la bibliothèque par le cycle HTTP Symfony.
        $client = new class('https://login.microsoftonline.com/'.$this->tenantId.'/v2.0', $this->clientId, $this->clientSecret) extends OpenIDConnectClient {
            public SessionInterface $session;
            public ?string $authorizationUrl = null;

            protected function verifyJWTClaims($claims, ?string $accessToken = null): bool
            {
                // Exiger le nonce attendu pour rattacher le jeton à cette tentative de connexion.
                $nonce = $this->getNonce();

                return \is_string($nonce) && '' !== $nonce
                    && \is_string($claims->nonce ?? null)
                    && hash_equals($nonce, $claims->nonce)
                    && parent::verifyJWTClaims($claims, $accessToken);
            }

            public function verifySignatures(string $jwt)
            {
                // Limiter la validation aux signatures asymétriques attendues de Microsoft Entra.
                if ('RS256' !== ($this->decodeJWT($jwt)->alg ?? null)) {
                    throw new \RuntimeException('Unexpected Entra signature algorithm.');
                }

                parent::verifySignatures($jwt);
            }

            public function redirect(string $url)
            {
                // Ne pas appeler header()/exit : le contrôleur doit produire la RedirectResponse.
                $this->authorizationUrl = $url;
            }

            protected function getSessionKey(string $key)
            {
                return $this->session->get($key, false);
            }

            protected function setSessionKey(string $key, $value)
            {
                $this->session->set($key, $value);
            }

            protected function unsetSessionKey(string $key)
            {
                $this->session->remove($key);
            }

            // Symfony enregistrera la session en fin de réponse ; éviter session_write_close() ici.
            protected function commitSession()
            {
            }
        };
        $client->session = $request->getSession();
        $client->setRedirectURL($this->redirectUri);
        // PKCE lie le code d’autorisation au vérificateur conservé dans la session.
        $client->setCodeChallengeMethod('S256');
        $client->providerConfigParam(['code_challenge_methods_supported' => ['S256']]);
        // Accepter uniquement l’émetteur du tenant configuré, jamais common ou un autre annuaire.
        $issuer = 'https://login.microsoftonline.com/'.$this->tenantId.'/v2.0';
        $client->setIssuerValidator(static fn (string $value): bool => $value === $issuer);
        $client->addScope(['profile']);
        $client->setTimeout(15);
        if (null !== $this->caFile && '' !== $this->caFile) {
            $client->setCertPath($this->caFile);
        }

        // La bibliothèque lit $_REQUEST : fournir la query Symfony et restaurer la globale même en cas d’erreur.
        $previousRequest = $_REQUEST;
        try {
            $_REQUEST = 'app_entra_callback' === $request->attributes->get('_route') ? $request->query->all() : [];
            if ('app_entra_callback' === $request->attributes->get('_route')) {
                // Vérifier state avant tout échange de code avec Microsoft pour refuser un retour non sollicité.
                $state = $request->query->get('state');
                $expected = $request->getSession()->get('openid_connect_state');
                if (!\is_string($state) || !\is_string($expected) || !hash_equals($expected, $state) || !$request->query->has('code')) {
                    throw new \RuntimeException('Invalid OIDC callback.');
                }
            }
            if ($client->authenticate()) {
                return $client->getVerifiedClaims();
            }

            return $client->authorizationUrl ?? throw new \RuntimeException('Missing authorization URL.');
        } finally {
            $_REQUEST = $previousRequest;
            if ('app_entra_callback' === $request->attributes->get('_route')) {
                // Consommer la tentative, réussie ou non : nonce, state et vérificateur ne sont pas réutilisables.
                foreach (['openid_connect_state', 'openid_connect_nonce', 'openid_connect_code_verifier'] as $key) {
                    $request->getSession()->remove($key);
                }
            }
        }
    }
}
