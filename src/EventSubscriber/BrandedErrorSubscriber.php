<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Active les pages d’erreur HTML de l’application, y compris en mode debug.
 * La sous-requête d’erreur Symfony possède ses propres attributs ; les logs restent disponibles.
 */
final class BrandedErrorSubscriber
{
    #[AsEventListener(priority: 128)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() && $event->getRequest()->attributes->get('exception') instanceof \Throwable
            && 'html' === $event->getRequest()->getRequestFormat()) {
            // showException désactive le rendu debug HTML sans supprimer la journalisation de l’exception.
            $event->getRequest()->attributes->set('showException', false);
        }
    }
}
