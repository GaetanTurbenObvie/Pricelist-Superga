<?php

namespace App\EventSubscriber;

use App\Service\SprintScope;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Twig\Environment;

final class SprintScopeSubscriber
{
    public function __construct(
        private readonly SprintScope $scope,
        private readonly Environment $twig,
    ) {
    }

    // Après le firewall et l’expiration de session, avant les contrôleurs et la résolution d’entités.
    #[AsEventListener(priority: -20)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $route = (string) $event->getRequest()->attributes->get('_route', '');
        if (!$this->scope->isAvailable($route)) {
            $event->setResponse(new Response($this->twig->render('sprint/unavailable.html.twig', [
                'required_sprint' => $this->scope->requiredSprint($route),
            ]), Response::HTTP_FORBIDDEN));
        }
    }
}
