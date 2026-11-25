<?php

namespace App\Service;

/**
 * Jour de référence des tarifs, calculé en Europe/Paris pour rester indépendant du fuseau du serveur.
 * Le tarif applicable à une date est déterminé par PriceSheets (dernière version complète commencée).
 */
class PriceResolver
{
    public function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
    }
}
