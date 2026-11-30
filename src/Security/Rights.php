<?php

namespace App\Security;

/**
 * Droits de l’application : un groupe de sécurité Entra par droit, un rôle Symfony par groupe.
 * L’ID d’objet de chaque groupe se règle dans la variable d’environnement indiquée (paramètre app.entra_groups).
 * Appartenir à au moins un de ces groupes donne l’entrée dans l’application.
 */
final class Rights
{
    /** Rôle => [variable d’environnement de l’ID du groupe, nom du groupe dans Entra]. */
    public const GROUPS = [
        'ROLE_PRODUITS' => ['ENTRA_GROUP_PRODUITS', 'PriceList - Produits'],
        'ROLE_CONFIGURATIONS' => ['ENTRA_GROUP_CONFIGURATIONS', 'PriceList - Configurations'],
        'ROLE_TARIFS' => ['ENTRA_GROUP_TARIFS', 'PriceList - Tarifs'],
        'ROLE_EXPORT' => ['ENTRA_GROUP_EXPORT', 'PriceList - Export'],
        'ROLE_AUGMENTATIONS' => ['ENTRA_GROUP_AUGMENTATIONS', 'PriceList - Augmentations'],
        'ROLE_CLIENTS' => ['ENTRA_GROUP_CLIENTS', 'PriceList - Clients'],
        'ROLE_REFERENTIELS' => ['ENTRA_GROUP_REFERENTIELS', 'PriceList - Référentiels'],
    ];
}
