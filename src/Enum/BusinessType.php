<?php

namespace App\Enum;

/**
 * Modèles commerciaux proposés pour un produit.
 * Les valeurs sont persistées en base et servent également de libellés dans les vues.
 */
enum BusinessType: string
{
    case ContractManufacturing = 'Contract Manufacturing';
    case FullService = 'Full Service';
}
