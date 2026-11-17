<?php

namespace App\Enum;

/**
 * Familles de produits proposées dans les formulaires et persistées par Doctrine.
 * Les valeurs textuelles sont stockées en base : les renommer nécessite une migration des données.
 */
enum ProductType: string
{
    case Soin = 'Soin';
    case Parfum = 'Parfum';
    case Copack = 'Copack';
}
