<?php

namespace App\Tests\Support;

use App\Entity\{Client, Produit, TypeOf, Site, PallierProduction, ConfigurationProduction, TypeVenteProduit, PriceList, TypeProduit, TypeBusiness};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\ConnectionException;

/**
 * Prépare les fixtures dans une base dédiée suffixée _test et ouvre une transaction.
 * Les tests sont ignorés si PostgreSQL est indisponible ; tearDown annule leurs écritures.
 */
trait PostgresqlData
{
    private EntityManagerInterface $em;
    private array $data;

    private function prepareData(): void
    {
        $this->em = self::getContainer()->get('doctrine')->getManager();
        try { $this->em->getConnection()->executeQuery('SELECT 1'); }
        catch (ConnectionException) { self::markTestSkipped('PostgreSQL indisponible : configurer .env.test.local et migrer la base de test.'); }
        self::assertStringEndsWith('_test', (string) $this->em->getConnection()->getDatabase(), 'Les tests doivent utiliser une base dédiée suffixée _test.');
        $this->em->getConnection()->beginTransaction();
        $client = (new Client())->setNomClient('Client démo test')->setAdresseSiegeClient('Paris');
        $of = (new TypeOf())->setLibelle('Conditionnement démo');
        $site = (new Site())->setLibelle('Site démo');
        $pallier = (new PallierProduction())->setSiteProduction($site)->setQuantiteConditionnee(1000)->setUniteConditionnement('UC')->setVolumeFabrique('250')->setUniteFabrication('L')->setPourcentageDePertes('3');
        $sale = (new TypeVenteProduit())->setLibelle('Produit fini démo');
        $typeProduit = (new TypeProduit())->setLibelle('Type produit démo');
        $typeBusiness = (new TypeBusiness())->setLibelle('Type business démo');
        $prefix = 'TEST-'.bin2hex(random_bytes(5));
        $a = (new Produit())->setReference($prefix.'-A')->setDesignation('Gel douche démo')->setClient($client)->setTypeProduit($typeProduit)->setTypeBusiness($typeBusiness)->setTolerancePlusMoins('0.5');
        $b = (new Produit())->setReference($prefix.'-B')->setDesignation('Shampoing démo')->setClient($client)->setTypeProduit($typeProduit)->setTypeBusiness($typeBusiness);
        $configuration = (new ConfigurationProduction())->setProduit($a)->setTypeOf($of)->setPallierProduction($pallier);
        $this->data = compact('client', 'of', 'site', 'pallier', 'sale', 'typeProduit', 'typeBusiness', 'a', 'b', 'configuration');
        foreach ($this->data as $entity) { $this->em->persist($entity); }
        $this->em->flush();
    }

    private function price(string $date, string $amount): PriceList
    {
        $price = (new PriceList())->setConfigurationProduction($this->data['configuration'])->setTypeVenteProduit($this->data['sale'])->setTarifUnitaire($amount)->setDateDebutValidite(new \DateTimeImmutable($date));
        $this->em->persist($price); $this->em->flush();
        return $price;
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) { $this->em->getConnection()->rollBack(); }
        parent::tearDown();
    }
}
