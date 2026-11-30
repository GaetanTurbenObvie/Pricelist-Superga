<?php

namespace App\Service;

/**
 * Espaces du menu latéral, dans leur ordre d’affichage, avec le rôle (groupe Entra) qui y donne accès.
 * Le menu n’affiche que les espaces autorisés ; l’adresse de départ mène au premier d’entre eux (pas de page d’accueil).
 */
final class Navigation
{
    /** Route => [libellé, rôle]. */
    public const SPACES = [
        'products' => ['Produits', 'ROLE_PRODUITS'],
        'configurations' => ['Configurations', 'ROLE_CONFIGURATIONS'],
        'prices' => ['Tarifs', 'ROLE_TARIFS'],
        'clients' => ['Clients', 'ROLE_CLIENTS'],
        'reference_list' => ['Référentiels', 'ROLE_REFERENTIELS'],
    ];
}
