<?php

namespace App\Tests\Integration;

use App\Entity\{Client, PriceList, Produit, ProduitAmalgame};
use App\Enum\{ProductType, BusinessType};
use App\Service\{PriceResolver, ProductDeletionManager, ProductAmalgameManager, ReferenceManager};
use App\Repository\{PriceListRepository, ProduitAmalgameRepository};
use App\Tests\Support\PostgresqlData;
use Doctrine\DBAL\Exception\{UniqueConstraintViolationException, DriverException};
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Vérifie les contraintes métier avec PostgreSQL réel, dans une transaction annulée après chaque test.
 */
#[Group('postgresql')]
class BusinessRulesTest extends KernelTestCase
{
    use PostgresqlData;

    protected function setUp(): void { self::bootKernel(); $this->prepareData(); }

    private function amalgames(): ProductAmalgameManager { return self::getContainer()->get(ProductAmalgameManager::class); }

    private function productOf(Client $client, string $suffix): Produit
    {
        $product = (new Produit())->setReference('TEST-'.bin2hex(random_bytes(5)).'-'.$suffix)->setDesignation('Produit '.$suffix)->setClient($client)->setTypeProduit(ProductType::Soin)->setTypeBusiness(BusinessType::FullService);
        $this->em->persist($product); $this->em->flush();
        return $product;
    }

    public function testProductCannotBeAmalgamatedWithItself(): void
    {
        $this->expectException(\DomainException::class);
        $this->amalgames()->add($this->data['a'], $this->data['a']);
    }

    public function testProductCanOnlyBeAmalgamatedWithProductOfSameClient(): void
    {
        $other = (new Client())->setNomClient('Autre client démo')->setAdresseSiegeClient('Lyon');
        $this->em->persist($other); $this->em->flush();
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('même client');
        $this->amalgames()->add($this->data['a'], $this->productOf($other, 'X'));
    }

    public function testAmalgameIsReciprocalAndRemovedInBothDirections(): void
    {
        $a = $this->data['a']; $b = $this->data['b'];
        $repo = self::getContainer()->get(ProduitAmalgameRepository::class);
        $this->amalgames()->add($a, $b);
        self::assertNotNull($repo->pair($a, $b)); self::assertNotNull($repo->pair($b, $a));
        self::assertTrue($a->isAmalgamable()); self::assertTrue($b->isAmalgamable());
        self::assertSame([$b], $repo->amalgamatedWith($a)); self::assertSame([$a], $repo->amalgamatedWith($b));

        $this->amalgames()->remove($b, $a);
        self::assertNull($repo->pair($a, $b)); self::assertNull($repo->pair($b, $a));
        // Cardinalité 1,N : sans amalgame restant, les deux produits repassent à « Non ».
        self::assertFalse($a->isAmalgamable()); self::assertFalse($b->isAmalgamable());
    }

    public function testExistingAmalgameCannotBeAddedAgainInReverseOrder(): void
    {
        $this->amalgames()->add($this->data['a'], $this->data['b']);
        $this->expectException(\DomainException::class);
        $this->amalgames()->add($this->data['b'], $this->data['a']);
    }

    public function testAmalgamableProductNeedsAtLeastOneAmalgame(): void
    {
        $a = $this->data['a']->setAmalgamable(true); $this->em->flush();
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('au moins un produit');
        $this->amalgames()->replace($a, []);
    }

    public function testNonAmalgamableProductCannotReceiveAmalgames(): void
    {
        $this->expectException(\DomainException::class);
        $this->amalgames()->replace($this->data['a'], [$this->data['b']]);
    }

    public function testReplaceSynchronisesBothSidesAndKeepsPartnersConsistent(): void
    {
        $a = $this->data['a']->setAmalgamable(true); $b = $this->data['b']; $c = $this->productOf($this->data['client'], 'C');
        $repo = self::getContainer()->get(ProduitAmalgameRepository::class);
        $this->amalgames()->replace($a, [$b, $c]);
        self::assertCount(2, $repo->amalgamatedWith($a));
        self::assertTrue($b->isAmalgamable()); self::assertTrue($c->isAmalgamable());

        $this->amalgames()->replace($a, [$c]);
        self::assertSame([$c], $repo->amalgamatedWith($a));
        self::assertSame([], $repo->amalgamatedWith($b));
        self::assertFalse($b->isAmalgamable(), 'B n’a plus d’amalgame : il repasse à « Non ».');
        self::assertTrue($c->isAmalgamable());
    }

    public function testCandidatesAreOtherProductsOfSameClientOnly(): void
    {
        $other = (new Client())->setNomClient('Autre client démo')->setAdresseSiegeClient('Lyon');
        $this->em->persist($other); $this->em->flush();
        $foreign = $this->productOf($other, 'X');
        $candidates = self::getContainer()->get(ProduitAmalgameRepository::class)->candidates($this->data['a']);
        self::assertContains($this->data['b'], $candidates);
        self::assertNotContains($this->data['a'], $candidates);
        self::assertNotContains($foreign, $candidates);
    }

    public function testPallierStoresSiteUnitsAndLossPercentage(): void
    {
        $this->em->clear();
        $pallier = $this->em->find(\App\Entity\PallierProduction::class, $this->data['pallier']->getId());
        self::assertSame('Site démo', $pallier->getSiteProduction());
        self::assertSame('UC', $pallier->getUniteConditionnement());
        self::assertSame('L', $pallier->getUniteFabrication());
        self::assertSame('3.0000', $pallier->getPourcentageDePertes());
        self::assertSame('250.0000', $pallier->getVolumeFabrique());
    }

    public function testDatabaseRejectsNegativeLossPercentage(): void
    {
        try {
            $this->em->getConnection()->executeStatement('UPDATE pallier_production SET pourcentage_de_pertes = -1 WHERE id_pallier = ?', [$this->data['pallier']->getId()]);
            self::fail('La base doit refuser un pourcentage de pertes négatif.');
        } catch (DriverException $e) {
            self::assertSame('23514', $e->getSQLState());
            self::assertStringContainsString('chk_pourcentage_de_pertes', $e->getMessage());
        }
    }

    /** Même site (casse et espaces ignorés), mêmes quantité, volume et unités : refusé, même avec d’autres pertes. */
    public function testIdenticalPallierIsRejectedButItselfCanBeSaved(): void
    {
        $validator = self::getContainer()->get('validator');
        $copy = (new \App\Entity\PallierProduction())->setSiteProduction('  site   DÉMO ')->setQuantiteConditionnee(1000)->setUniteConditionnement('UC')->setVolumeFabrique('250')->setUniteFabrication('L')->setPourcentageDePertes('5');
        self::assertSame('site DÉMO', $copy->getSiteProduction());
        $violations = $validator->validate($copy);
        self::assertCount(1, $violations);
        self::assertStringContainsString('Un pallier identique existe déjà', $violations[0]->getMessage());
        // Un autre volume suffit à distinguer le pallier ; le pallier existant reste modifiable.
        self::assertCount(0, $validator->validate($copy->setVolumeFabrique('300')));
        self::assertCount(0, $validator->validate($this->data['pallier']->setPourcentageDePertes('4')));
        // Les unités doivent venir des listes de l’application.
        self::assertGreaterThan(0, count($validator->validate((new \App\Entity\PallierProduction())->setSiteProduction('Autre')->setQuantiteConditionnee(1)->setUniteConditionnement('litre')->setVolumeFabrique('1')->setUniteFabrication('litre')->setPourcentageDePertes('0'))));
    }

    /** Liste des produits : recherche sur la référence, la désignation ou le nom du client, filtre par client. */
    public function testProductListSearchesClientNameAndFiltersByClient(): void
    {
        $repo = self::getContainer()->get(\App\Repository\ProduitRepository::class);
        $fields = (new \App\Service\Catalog($this->em))->definition('products')['search'];
        $other = (new Client())->setNomClient('Autre client démo')->setAdresseSiegeClient('Lyon');
        $this->em->persist($other); $this->em->flush();
        self::assertSame([$this->data['b']], $repo->search('shampoing démo', $fields, [], 1)['items']);
        $byName = $repo->search('client démo test', $fields, [], 1)['items'];
        self::assertCount(2, $byName); self::assertContains($this->data['a'], $byName);
        self::assertSame(2, $repo->search('', $fields, ['client' => (string) $this->data['client']->getId()], 1)['total']);
        self::assertSame(0, $repo->search('', $fields, ['client' => (string) $other->getId()], 1)['total']);
    }

    public function testFuturePriceDoesNotReplaceCurrentPrice(): void
    {
        $old = $this->price('2026-06-01', '0.35'); $this->price('2026-11-01', '0.38');
        self::assertSame($old, self::getContainer()->get(PriceResolver::class)->getApplicablePrice($old, new \DateTimeImmutable('2026-10-07')));
    }

    public function testExactStartDateMakesNewPriceApplicable(): void
    {
        $old = $this->price('2026-06-01', '0.35'); $new = $this->price('2026-11-01', '0.38');
        self::assertSame($new, self::getContainer()->get(PriceResolver::class)->getApplicablePrice($old, new \DateTimeImmutable('2026-11-01 23:59:59')));
    }

    public function testPreviousPriceBecomesHistorical(): void
    {
        $old = $this->price('2026-06-01', '0.35'); $new = $this->price('2026-11-01', '0.38');
        $resolver = self::getContainer()->get(PriceResolver::class); $date = new \DateTimeImmutable('2026-11-01');
        self::assertSame('Historique', $resolver->getStatus($old, $date)); self::assertSame('Actif', $resolver->getStatus($new, $date));
        self::assertSame([$new, $old], $resolver->getHistory($old));
    }

    public function testNextPriceIsEarliestFutureVersion(): void
    {
        $old = $this->price('2026-06-01', '0.35'); $next = $this->price('2026-11-01', '0.38'); $last = $this->price('2027-01-01', '0.41');
        $resolver = self::getContainer()->get(PriceResolver::class);
        self::assertSame($next, $resolver->getNextPrice($old, new \DateTimeImmutable('2026-10-07')));
        self::assertSame($last, $resolver->getNextPrice($old, new \DateTimeImmutable('2026-11-01')));
        self::assertNull($resolver->getNextPrice($old, new \DateTimeImmutable('2027-01-01')));
    }

    /** Unicité de la combinaison configuration + type de vente à une date : validation serveur puis index uniq_price_combination. */
    public function testSameCombinationAndDateIsForbidden(): void
    {
        $existing = $this->price('2026-09-01', '0.35');
        $copy = clone $existing;
        (new \ReflectionProperty($copy, 'id'))->setValue($copy, null);
        $violations = self::getContainer()->get('validator')->validate($copy);
        self::assertGreaterThan(0, count($violations));
        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage('uniq_price_combination');
        $this->price('2026-09-01', '0.38');
    }

    public function testOtherSaleTypeCreatesDifferentCombination(): void
    {
        $this->price('2026-09-01', '0.35');
        $sale = (new \App\Entity\TypeVenteProduit())->setLibelle('Vrac démo');
        $this->em->persist($sale); $this->em->flush();
        $other = (new PriceList())->setConfigurationProduction($this->data['configuration'])->setTypeVenteProduit($sale)->setTarifUnitaire('0.20')->setDateDebutValidite(new \DateTimeImmutable('2026-09-01'));
        self::assertCount(0, self::getContainer()->get('validator')->validate($other));
        $this->em->persist($other); $this->em->flush();
        $rows = self::getContainer()->get(PriceListRepository::class)->searchCombinations($this->data['a']->getReference(), 'active', 1, new \DateTimeImmutable('2026-10-07'));
        self::assertSame(2, $rows['total']);
    }

    public function testUsedReferenceCannotBeDeleted(): void
    {
        $this->expectException(\DomainException::class);
        self::getContainer()->get(ReferenceManager::class)->delete($this->data['of']);
    }

    public function testDeletingProductAlsoDeletesItsConfigurationsPricesAndAmalgames(): void
    {
        $this->price('2026-09-01', '0.35');
        $this->amalgames()->add($this->data['a'], $this->data['b']);

        self::getContainer()->get(ProductDeletionManager::class)->deleteProduct($this->data['a']);

        $connection = $this->em->getConnection();
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM produit WHERE id_produit = ?', [$this->data['a']->getId()]));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM configuration_production WHERE produit = ?', [$this->data['a']->getId()]));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM price_list WHERE configuration_production = ?', [$this->data['configuration']->getId()]));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM produit_amalgame WHERE produit = ? OR produit_amalgame = ?', [$this->data['a']->getId(), $this->data['a']->getId()]));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM produit WHERE id_produit = ?', [$this->data['b']->getId()]));
        // B n’a plus d’amalgame : la cardinalité 1,N le repasse à « Non ».
        self::assertFalse((bool) $connection->fetchOne('SELECT amalgamable FROM produit WHERE id_produit = ?', [$this->data['b']->getId()]));
    }

    public function testDeletingConfigurationAlsoDeletesItsPriceHistory(): void
    {
        $this->price('2026-09-01', '0.35');

        self::getContainer()->get(ProductDeletionManager::class)->deleteConfiguration($this->data['configuration']);

        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM configuration_production WHERE id_configuration = ?', [$this->data['configuration']->getId()]));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM price_list WHERE configuration_production = ?', [$this->data['configuration']->getId()]));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM produit WHERE id_produit = ?', [$this->data['a']->getId()]));
    }

    public function testDatabaseRejectsSelfAmalgame(): void
    {
        $pair = (new ProduitAmalgame())->setProduit($this->data['a'])->setProduitAmalgame($this->data['a']);
        $this->em->persist($pair);
        try {
            $this->em->flush();
            self::fail('La base doit refuser un amalgame d’un produit avec lui-même.');
        } catch (DriverException $e) {
            self::assertSame('23514', $e->getSQLState());
            self::assertStringContainsString('chk_amalgame_distinct', $e->getMessage());
        }
    }

    public function testDatabaseRejectsDuplicateAmalgame(): void
    {
        $this->amalgames()->add($this->data['a'], $this->data['b']);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->persist((new ProduitAmalgame())->setProduit($this->data['a'])->setProduitAmalgame($this->data['b']));
        $this->em->flush();
    }
}
