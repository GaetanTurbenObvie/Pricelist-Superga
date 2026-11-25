<?php

namespace App\Tests\Repository;

use App\Repository\PriceListRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Vérifie que les requêtes de la liste des tarifs compilent contre le schéma PostgreSQL.
 */
class QueryTest extends KernelTestCase
{
    public function testPriceListQueriesCompileForPostgresql(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();
        $repo = self::getContainer()->get(PriceListRepository::class);
        // Création : uniquement les configurations sans price list.
        $sql = $repo->unpricedConfigurations($em->getRepository(\App\Entity\ConfigurationProduction::class))->getQuery()->getSQL();
        self::assertStringContainsString('NOT EXISTS', $sql);
        self::assertStringContainsString('price_list', $sql);
    }
}
