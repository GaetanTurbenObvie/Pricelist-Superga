<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Expire la session après dix minutes d’inactivité sur les requêtes principales.
 * Ce délai glissant complète la date d’expiration du jeton Entra.
 */
final class AuthenticationTimeoutSubscriber implements EventSubscriberInterface
{
    private const TIMEOUT_SECONDS = 600;
    private const LAST_ACTIVITY_KEY = 'last_activity';

    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Exécuter après le firewall pour disposer de l’utilisateur restauré depuis la session.
        return [KernelEvents::REQUEST => ['onKernelRequest', -10], LoginSuccessEvent::class => 'onLoginSuccess'];
    }

    /**
     * Une connexion réussie repart d’une activité « maintenant ». Sinon la session reprend l’heure
     * de l’ancienne session (migrée à la connexion) et la première page renvoie aussitôt vers la connexion.
     */
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        if ($event->getRequest()->hasSession()) {
            $event->getRequest()->getSession()->set(self::LAST_ACTIVITY_KEY, time());
        }
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (\in_array($request->attributes->get('_route'), ['app_login', 'app_logout', '_logout_main'], true)) {
            return;
        }

        $token = $this->tokenStorage->getToken();
        if (null === $token || !$token->getUser() instanceof UserInterface || !$request->hasSession()) {
            return;
        }

        $session = $request->getSession();
        $now = time();
        $lastActivity = $session->get(self::LAST_ACTIVITY_KEY);

        if (\is_int($lastActivity) && $now - $lastActivity > self::TIMEOUT_SECONDS) {
            // Supprimer à la fois les données de session et le token en mémoire de cette requête.
            $session->invalidate();
            $this->tokenStorage->setToken(null);
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_login')));

            return;
        }

        $session->set(self::LAST_ACTIVITY_KEY, $now);
    }
}
