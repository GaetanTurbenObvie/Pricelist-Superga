<?php

namespace App\Enum;

/**
 * Façon dont un type de vente (élément du prix de vente) est compté.
 * Unitaire : montant par unité ; additionné dans le prix de vente unitaire.
 * Global : montant global (ex. réglage), additionné dans le prix de vente global (avec la Fabrication au palier) ; jamais divisé par la quantité du palier.
 * Palier : montant pour tout le palier de production, réservé au type « Fabrication » figé par l’application (revue du sprint 3).
 * Les valeurs sont persistées en base et servent également de libellés dans les vues.
 */
enum ModeTypeVente: string
{
    case Unitaire = 'Unitaire';
    case Global = 'Global';
    case Palier = 'Palier';
}
