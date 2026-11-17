<?php

namespace App\Tests\Repository;

use App\Entity\PriceList;
use App\Repository\PriceListRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Vérifie les requêtes de catalogue et de tarifs contre le schéma PostgreSQL de test.
 */
class QueryTest extends KernelTestCase
{
    public function testCombinationQueriesCompileForPostgresql(): void
    {
        self::bootKernel();
        $repo = self::getContainer()->get(PriceListRepository::class);
        foreach (['', 'active', 'future'] as $status) {
            $query = $repo->combinationQuery('gel', $status, new \DateTimeImmutable('2026-10-07'))->getQuery();
            self::assertStringContainsString('price_list', $query->getSQL());
            self::assertStringContainsString('type_vente_produit', $query->getSQL());
        }
        // La combinaison tarifaire ne porte plus que sur la configuration et le type de vente.
        $sql = $repo->combination(new PriceList())->getQuery()->getSQL();
        self::assertStringContainsString('configuration_production = ?', $sql);
        self::assertStringContainsString('type_vente_produit = ?', $sql);
    }
}
