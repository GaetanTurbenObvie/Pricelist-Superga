<?php

namespace App\Controller;

use App\Service\Navigation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pas de page d’accueil (ni tableau de bord, choix de Valerian) : l’adresse de départ et le logo
 * mènent directement au premier espace du menu.
 */
class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(): Response
    {
        return $this->redirectToRoute(array_key_first(Navigation::SPACES));
    }
}
