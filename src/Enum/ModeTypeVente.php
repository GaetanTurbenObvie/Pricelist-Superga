<?php

namespace App\Enum;

/**
 * Façon dont un type de vente (élément du prix de vente) est compté.
 * Unitaire : ramené à l’unité (cas général). Global : ramené à l’ordre de fabrication,
 * quand on ne peut pas le ramener à l’unité (ex. coût de réglage).
 * Les valeurs sont persistées en base et servent également de libellés dans les vues.
 */
enum ModeTypeVente: string
{
    case Unitaire = 'Unitaire';
    case Global = 'Global';
}
