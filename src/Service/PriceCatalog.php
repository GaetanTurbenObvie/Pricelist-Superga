<?php

namespace App\Service;

use App\Repository\PriceListRepository;

/**
 * Prépare la liste tarifaire avec, pour chaque combinaison, sa version active et la suivante.
 * La pagination porte sur les combinaisons, pas sur toutes leurs versions historiques.
 */
class PriceCatalog
{
    public function __construct(private PriceListRepository $prices, private PriceResolver $resolver) {}

    public function search(string $query, string $status, int $page): array
    {
        $rows = [];
        $result = $this->prices->searchCombinations($query, $status, $page, $this->resolver->today());
        foreach ($result['items'] as $price) {
            $current = $this->resolver->getCurrentPrice($price);
            $next = $this->resolver->getNextPrice($price);
            $rows[] = compact('price', 'current', 'next');
        }
        $result['items'] = $rows;
        return $result;
    }

    public function activeCount(): int
    {
        $count = 0;
        foreach ($this->prices->combinations() as $price) { if ($this->resolver->getCurrentPrice($price)) { ++$count; } }
        return $count;
    }
}
