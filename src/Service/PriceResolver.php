<?php

namespace App\Service;

use App\Entity\PriceList;
use App\Repository\PriceListRepository;

/**
 * Point d’entrée métier pour résoudre les versions tarifaires à une date donnée.
 * Le jour courant est calculé en Europe/Paris pour rester indépendant du fuseau du serveur.
 */
class PriceResolver
{
    public function __construct(private PriceListRepository $prices) {}

    public function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
    }

    /** La ligne fournie identifie la combinaison ; null signifie qu’aucune version n’a encore pris effet. */
    public function getApplicablePrice(PriceList $combination, \DateTimeInterface $date): ?PriceList
    {
        return $this->prices->applicable($combination, $date);
    }

    public function getCurrentPrice(PriceList $combination): ?PriceList
    {
        return $this->getApplicablePrice($combination, $this->today());
    }

    public function getNextPrice(PriceList $combination, ?\DateTimeInterface $date = null): ?PriceList
    {
        return $this->prices->next($combination, $date ?? $this->today());
    }

    public function getHistory(PriceList $combination): array
    {
        return $this->prices->history($combination);
    }

    public function getStatus(PriceList $price, ?\DateTimeInterface $date = null): string
    {
        $date ??= $this->today();
        if ($price->getDateDebutValidite()->format('Y-m-d') > $date->format('Y-m-d')) {
            return 'À venir';
        }
        // Le statut n’est pas stocké : il dépend du jour consulté et de la dernière version applicable.
        $active = $this->getApplicablePrice($price, $date);
        return $active && ($active === $price || (null !== $price->getId() && $active->getId() === $price->getId())) ? 'Actif' : 'Historique';
    }
}
