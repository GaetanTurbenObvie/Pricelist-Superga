<?php

namespace App\Controller;

use App\Repository\{ProduitRepository, ConfigurationProductionRepository, ClientRepository, PriceListRepository};
use App\Service\PriceResolver;
use App\Service\SprintScope;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Compose les compteurs et les dernières données de la page d’accueil.
 * « Tarifs actifs » : configurations dont la price list a un tarif en vigueur.
 */
class DashboardController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(ProduitRepository $products, ConfigurationProductionRepository $configurations, ClientRepository $clients, PriceListRepository $prices, PriceResolver $resolver, SprintScope $scope): Response
    {
        if (!$scope->isAvailable('dashboard')) {
            return $this->render('sprint/home.html.twig');
        }

        return $this->render('dashboard.html.twig', ['counts' => ['Produits' => $products->count([]), 'Configurations' => $configurations->count([]), 'Tarifs actifs' => $prices->countInForce($resolver->today()), 'Clients' => $clients->count([])], 'products' => $products->findBy([], ['id' => 'DESC'], 5), 'prices' => $prices->findBy([], ['dateDebutValidite' => 'DESC'], 5)]);
    }
}
