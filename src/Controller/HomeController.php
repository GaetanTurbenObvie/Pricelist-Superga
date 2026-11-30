<?php

namespace App\Controller;

use App\Service\Navigation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pas de page d’accueil (ni tableau de bord, choix de Valerian) : l’adresse de départ et le logo
 * mènent directement au premier espace du menu autorisé ; à défaut, à l’export s’il est autorisé.
 */
class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(): Response
    {
        foreach (Navigation::SPACES as $route => [, $role]) {
            if ($this->isGranted($role)) {
                return $this->redirectToRoute($route);
            }
        }
        if ($this->isGranted('ROLE_EXPORT')) {
            return $this->redirectToRoute('prices_export');
        }

        // Membre d’un groupe sans écran (Augmentations, pas encore développé) : rien à afficher.
        throw $this->createAccessDeniedException();
    }
}
