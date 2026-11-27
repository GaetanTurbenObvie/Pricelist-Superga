<?php

namespace App\Service;

/**
 * Espaces du menu latéral, dans leur ordre d’affichage.
 * L’adresse de départ de l’application mène au premier espace (pas de page d’accueil).
 * Plus tard : liste filtrée par les droits du groupe Entra, l’arrivée suit le premier espace autorisé.
 */
final class Navigation
{
    public const SPACES = ['products' => 'Produits', 'configurations' => 'Configurations', 'prices' => 'Tarifs', 'clients' => 'Clients', 'reference_list' => 'Référentiels'];
}
