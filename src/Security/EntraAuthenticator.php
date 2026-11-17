<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\{Request, Response, RedirectResponse};
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\{AuthenticationException, CustomUserMessageAuthenticationException};
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\{Passport, SelfValidatingPassport};
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Transforme le retour Microsoft validé en authentification Symfony.
 * Seul un utilisateur accepté par EntraAccess peut recevoir un passeport authentifié.
 */
final class EntraAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(private EntraOidc $oidc, private EntraAccess $access, private UrlGeneratorInterface $urls, private EntraDiagnostic $diagnostic)
    {
    }

    public function supports(Request $request): ?bool
    {
        return 'app_entra_callback' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): Passport
    {
        $claims = null;
        try {
            $claims = $this->oidc->authenticate($request);
            if (!\is_object($claims)) {
                throw new \RuntimeException('Missing verified claims.');
            }
            $user = $this->access->userFromVerifiedClaims($claims);
        } catch (CustomUserMessageAuthenticationException $exception) {
            // Refus après un retour Microsoft valide : journaliser la raison (groupe absent du jeton, autre annuaire…).
            if (\is_object($claims)) {
                $this->diagnostic->accessRefused($claims);
            }
            throw $exception;
        } catch (\Throwable $exception) {
            $this->diagnostic->technicalFailure('retour de Microsoft et vérification du jeton', $exception);
            throw new CustomUserMessageAuthenticationException('La connexion Microsoft a échoué. Veuillez réessayer.', [], 0, $exception);
        }

        // Les preuves ont déjà été vérifiées par OIDC et le contrôle de groupe ; aucun mot de passe local.
        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return new RedirectResponse($this->urls->generate('home'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $request->getSession()->getFlashBag()->add('error', $exception instanceof CustomUserMessageAuthenticationException ? $exception->getMessageKey() : 'Connexion refusée.');

        return new RedirectResponse($this->urls->generate('app_login'));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse($this->urls->generate('app_login'));
    }
}
