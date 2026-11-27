<?php

namespace App\Tests\Integration;

use App\Entity\{Client, PriceList, Produit, ProduitAmalgame};
use App\Service\{ProductDeletionManager, ProductAmalgameManager, ReferenceManager};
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
        $product = (new Produit())->setReference('TEST-'.bin2hex(random_bytes(5)).'-'.$suffix)->setDesignation('Produit '.$suffix)->setClient($client)->setTypeProduit($this->data['typeProduit'])->setTypeBusiness($this->data['typeBusiness']);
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
        self::assertSame('Site démo', $pallier->getSiteProduction()->getLibelle());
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

    /** Un produit peut avoir plusieurs configurations, mais pas deux fois le même type d’OF avec le même pallier. */
    public function testDuplicateConfigurationIsRejectedButOtherPallierIsAllowed(): void
    {
        $validator = self::getContainer()->get('validator');
        $copy = (new \App\Entity\ConfigurationProduction())->setProduit($this->data['a'])->setTypeOf($this->data['of'])->setPallierProduction($this->data['pallier']);
        $violations = $validator->validate($copy);
        self::assertCount(1, $violations);
        self::assertSame('pallierProduction', $violations[0]->getPropertyPath());
        self::assertStringContainsString('Cette configuration existe déjà', $violations[0]->getMessage());
        self::assertCount(0, $validator->validate($this->data['configuration']), 'La configuration existante reste modifiable.');
        // Même produit, autre pallier : une deuxième configuration est permise.
        $bigger = (new \App\Entity\PallierProduction())->setSiteProduction($this->data['site'])->setQuantiteConditionnee(5000)->setUniteConditionnement('UC')->setVolumeFabrique('1250')->setUniteFabrication('L')->setPourcentageDePertes('2');
        $this->em->persist($bigger); $this->em->flush();
        self::assertCount(0, $validator->validate($copy->setPallierProduction($bigger)));
        // La base refuse aussi le doublon si la validation est contournée.
        $this->em->persist((new \App\Entity\ConfigurationProduction())->setProduit($this->data['a'])->setTypeOf($this->data['of'])->setPallierProduction($this->data['pallier']));
        try {
            $this->em->flush();
            self::fail('La base doit refuser une configuration en double.');
        } catch (UniqueConstraintViolationException $e) {
            self::assertStringContainsString('uniq_configuration', $e->getMessage());
        }
    }

    /** Même site, mêmes quantité, volume et unités : refusé, même avec d’autres pertes. */
    public function testIdenticalPallierIsRejectedButItselfCanBeSaved(): void
    {
        $validator = self::getContainer()->get('validator');
        $copy = (new \App\Entity\PallierProduction())->setSiteProduction($this->data['site'])->setQuantiteConditionnee(1000)->setUniteConditionnement('UC')->setVolumeFabrique('250')->setUniteFabrication('L')->setPourcentageDePertes('3.0');
        $violations = $validator->validate($copy);
        self::assertCount(1, $violations);
        self::assertStringContainsString('Un pallier identique existe déjà', $violations[0]->getMessage());
        // Un autre % de pertes, une autre unité ou un autre volume suffit à distinguer le pallier ; le pallier existant reste modifiable.
        self::assertCount(0, $validator->validate((clone $copy)->setPourcentageDePertes('2')));
        self::assertCount(0, $validator->validate((clone $copy)->setUniteFabrication('KG')));
        self::assertCount(0, $validator->validate($copy->setVolumeFabrique('300')));
        self::assertSame('Site démo · 1 000 UC · 300 L · 3 % pertes', (string) $copy);
        self::assertCount(0, $validator->validate($this->data['pallier']->setPourcentageDePertes('4')));
        // Les unités doivent venir des listes de l’application.
        self::assertGreaterThan(0, count($validator->validate((new \App\Entity\PallierProduction())->setSiteProduction($this->data['site'])->setQuantiteConditionnee(1)->setUniteConditionnement('litre')->setVolumeFabrique('1')->setUniteFabrication('litre')->setPourcentageDePertes('0'))));
    }

    /** Un site ne s’écrit qu’une fois : même libellé à la casse, aux accents ou aux espaces près refusé. */
    public function testSiteLabelIsUniqueIgnoringCaseAccentsAndSpaces(): void
    {
        $validator = self::getContainer()->get('validator');
        $copy = (new \App\Entity\Site())->setLibelle('  SITE   demo ');
        self::assertSame('SITE demo', $copy->getLibelle());
        $violations = $validator->validate($copy);
        self::assertCount(1, $violations);
        self::assertSame('Ce site existe déjà.', $violations[0]->getMessage());
        self::assertCount(0, $validator->validate((new \App\Entity\Site())->setLibelle('Autre site démo')));
        // Le site existant reste modifiable.
        self::assertCount(0, $validator->validate($this->data['site']->setDescription('Modifié')));
    }

    /** Un site utilisé par un pallier ne peut pas être supprimé ; un site libre, si. */
    public function testUsedSiteCannotBeDeleted(): void
    {
        $manager = self::getContainer()->get(ReferenceManager::class);
        $free = (new \App\Entity\Site())->setLibelle('Site libre démo');
        $this->em->persist($free); $this->em->flush();
        $id = $free->getId();
        $manager->delete($free);
        self::assertNull($this->em->find(\App\Entity\Site::class, $id));
        $this->expectException(\DomainException::class);
        $manager->delete($this->data['site']);
    }

    /** Copie d’un produit : même client, mêmes informations et configurations, tarif en vigueur et à venir (pas l’historique), mêmes amalgames + l’original. */
    public function testProductCopyTakesConfigurationsCurrentAndUpcomingPricesAndAmalgames(): void
    {
        $a = $this->data['a'];
        $this->amalgames()->add($a, $this->data['b']);
        $this->price('2025-01-01', '0.90');
        $this->price('2026-09-01', '1.00');
        $this->price('2099-01-01', '1.10');
        $copier = self::getContainer()->get(\App\Service\ProductCopier::class);
        self::assertSame(2, $copier->summary($a)['tarifs']);
        $copy = $copier->prepare($a)->setReference($a->getReference().'-B');
        $copier->copy($a, $copy);
        $id = $copy->getId();
        $this->em->clear();

        $copy = $this->em->find(Produit::class, $id);
        $a = $this->em->find(Produit::class, $this->data['a']->getId());
        self::assertSame($a->getClient()->getId(), $copy->getClient()->getId());
        self::assertSame([$a->getDesignation(), $a->getTypeProduit()->getId(), $a->getTypeBusiness()->getId(), $a->getTolerancePlusMoins()],
            [$copy->getDesignation(), $copy->getTypeProduit()->getId(), $copy->getTypeBusiness()->getId(), $copy->getTolerancePlusMoins()]);
        $configurations = $this->em->getRepository(\App\Entity\ConfigurationProduction::class)->findBy(['produit' => $copy]);
        self::assertCount(1, $configurations);
        self::assertSame($this->data['configuration']->getTypeOf()->getId(), $configurations[0]->getTypeOf()->getId());
        self::assertSame($this->data['configuration']->getPallierProduction()->getId(), $configurations[0]->getPallierProduction()->getId());
        // Tarif en vigueur et tarif à venir, avec leurs dates ; pas l’historique de 2025.
        $prices = $this->em->getRepository(PriceList::class)->findBy(['configurationProduction' => $configurations[0]], ['dateDebutValidite' => 'ASC']);
        self::assertSame(['2026-09-01' => '1.000000', '2099-01-01' => '1.100000'], array_combine(array_map(fn (PriceList $p) => $p->getDateDebutValidite()->format('Y-m-d'), $prices), array_map(fn (PriceList $p) => $p->getTarifUnitaire(), $prices)));
        // Amalgamé avec les mêmes produits que l’original, et avec l’original.
        $partners = array_map(fn (Produit $p) => $p->getId(), self::getContainer()->get(ProduitAmalgameRepository::class)->amalgamatedWith($copy));
        sort($partners);
        self::assertSame([$this->data['a']->getId(), $this->data['b']->getId()], $partners);
        self::assertTrue($copy->isAmalgamable());
    }

    /** Revue du sprint 3 : types de produit et de business en référentiel ; libellé unique, suppression refusée tant qu’un produit l’utilise. */
    public function testProductAndBusinessTypesAreReferences(): void
    {
        $validator = self::getContainer()->get('validator');
        // Valeurs proposées jusqu’ici, reprises par la migration.
        $produits = $this->em->getRepository(\App\Entity\TypeProduit::class);
        foreach (['Soin', 'Parfum', 'Copack'] as $libelle) { self::assertNotNull($produits->findOneBy(['libelle' => $libelle]), $libelle); }
        foreach (['Contract Manufacturing', 'Full Service'] as $libelle) { self::assertNotNull($this->em->getRepository(\App\Entity\TypeBusiness::class)->findOneBy(['libelle' => $libelle]), $libelle); }
        // Nouvelle valeur : ajoutée sans toucher au code ; un doublon (casse, accents, espaces) est refusé.
        $maquillage = (new \App\Entity\TypeProduit())->setLibelle('Maquillage');
        self::assertCount(0, $validator->validate($maquillage));
        self::assertGreaterThan(0, count($validator->validate((new \App\Entity\TypeProduit())->setLibelle('  soin '))));
        self::assertGreaterThan(0, count($validator->validate((new \App\Entity\TypeBusiness())->setLibelle('full  service'))));
        $this->em->persist($maquillage); $this->em->flush();
        $product = $this->productOf($this->data['client'], 'MAQ')->setTypeProduit($maquillage); $this->em->flush();
        self::assertSame('Maquillage', (string) $this->em->getRepository(Produit::class)->find($product->getId())->getTypeProduit());
        $manager = self::getContainer()->get(ReferenceManager::class);
        try { $manager->delete($this->data['typeBusiness']); self::fail('Type de business utilisé : suppression refusée.'); }
        catch (\DomainException) {}
        $free = (new \App\Entity\TypeBusiness())->setLibelle('Libre démo'); $this->em->persist($free); $this->em->flush();
        $manager->delete($free);
        $this->expectException(\DomainException::class);
        $manager->delete($maquillage);
    }

    /** Revue du sprint 3 : Fabrication figée au palier, Conditionnement figé en unitaire ; ni modifiables ni supprimables, pas de doublon. */
    public function testFabricationAndConditionnementAreFixed(): void
    {
        $types = $this->em->getRepository(\App\Entity\TypeVenteProduit::class);
        $fabrication = $types->findOneBy(['libelle' => 'Fabrication']);
        $conditionnement = $types->findOneBy(['libelle' => 'Conditionnement']);
        self::assertTrue($fabrication->isFige()); self::assertSame(\App\Enum\ModeTypeVente::Palier, $fabrication->getMode());
        self::assertSame('Coût au palier de production', $fabrication->getDescription());
        self::assertTrue($conditionnement->isFige()); self::assertSame(\App\Enum\ModeTypeVente::Unitaire, $conditionnement->getMode());
        self::assertFalse($this->data['sale']->isFige());
        $validator = self::getContainer()->get('validator');
        // Pas de second « Fabrication », même écrit autrement.
        self::assertGreaterThan(0, count($validator->validate((new \App\Entity\TypeVenteProduit())->setLibelle('fabrication'))));
        // Le mode palier n’appartient qu’à la Fabrication : un frais annexe est unitaire ou global.
        $annexe = (new \App\Entity\TypeVenteProduit())->setLibelle('Frais annexe démo')->setMode(\App\Enum\ModeTypeVente::Palier);
        self::assertSame(['mode'], array_map(fn ($v) => $v->getPropertyPath(), iterator_to_array($validator->validate($annexe))));
        self::assertCount(0, $validator->validate($annexe->setMode(\App\Enum\ModeTypeVente::Global)));
        $this->expectException(\DomainException::class);
        self::getContainer()->get(ReferenceManager::class)->delete($fabrication);
    }

    /** Type de vente : unitaire par défaut, global possible ; le mode est conservé en base. */
    public function testSaleTypeModeIsStored(): void
    {
        self::assertSame(\App\Enum\ModeTypeVente::Unitaire, $this->data['sale']->getMode());
        $global = (new \App\Entity\TypeVenteProduit())->setLibelle('Réglage démo')->setMode(\App\Enum\ModeTypeVente::Global);
        $this->em->persist($global); $this->em->flush(); $this->em->clear();
        self::assertSame(\App\Enum\ModeTypeVente::Global, $this->em->find(\App\Entity\TypeVenteProduit::class, $global->getId())->getMode());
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

    private function sheetAt(string $date): array
    {
        return self::getContainer()->get(\App\Service\PriceSheets::class)->forConfiguration($this->data['configuration'], new \DateTimeImmutable($date));
    }

    /** Sprint 4 (proposition, slide 27) : un tarif futur ne remplace pas le tarif actif avant sa date. */
    public function testFuturePriceDoesNotReplaceCurrentPrice(): void
    {
        $old = $this->price('2026-06-01', '0.35'); $new = $this->price('2026-11-01', '0.38');
        $sheet = $this->sheetAt('2026-10-07');
        self::assertSame([$old], $sheet['current']['prices']); self::assertSame([$new], $sheet['next']['prices']);
    }

    /** À la date de début, le nouveau tarif devient applicable. */
    public function testExactStartDateMakesNewPriceApplicable(): void
    {
        $this->price('2026-06-01', '0.35'); $new = $this->price('2026-11-01', '0.38');
        self::assertSame([$new], $this->sheetAt('2026-11-01')['current']['prices']);
    }

    /** L’ancien tarif apparaît en historique, remplacé à la date du nouveau ; aucune date de fin n’est stockée. */
    public function testPreviousPriceBecomesHistorical(): void
    {
        $old = $this->price('2026-06-01', '0.35'); $this->price('2026-11-01', '0.38');
        $previous = $this->sheetAt('2026-11-01')['previous'];
        self::assertSame([$old], $previous[0]['prices']); self::assertSame('2026-11-01', $previous[0]['replacedOn']->format('Y-m-d'));
    }

    public function testNextPriceIsEarliestFutureVersion(): void
    {
        $this->price('2026-06-01', '0.35'); $next = $this->price('2026-11-01', '0.38'); $last = $this->price('2027-01-01', '0.41');
        self::assertSame([$next], $this->sheetAt('2026-10-07')['next']['prices']);
        self::assertSame([$last], $this->sheetAt('2026-11-01')['next']['prices']);
        self::assertNull($this->sheetAt('2027-01-01')['next']);
    }

    /** Remplacer un tarif à venir : ses lignes sont supprimées avant la nouvelle saisie, le tarif en vigueur n’est pas touché. */
    public function testFutureVersionCanBeDeletedBeforeReplacement(): void
    {
        $current = $this->price('2026-06-01', '0.35'); $this->price('2027-01-01', '0.41');
        self::getContainer()->get(PriceListRepository::class)->deleteVersion($this->data['configuration'], new \DateTimeImmutable('2027-01-01'));
        $this->em->clear();
        $sheet = $this->sheetAt('2026-11-24');
        self::assertNull($sheet['next']); self::assertSame($current->getId(), $sheet['current']['prices'][0]->getId());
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
        // Une seule configuration dans la liste des tarifs, avec un tarif de deux éléments.
        $rows = self::getContainer()->get(PriceListRepository::class)->searchConfigurations($this->data['a']->getReference(), 'active', '', 1, new \DateTimeImmutable('2026-10-07'));
        self::assertSame(1, $rows['total']);
        self::assertCount(2, $this->sheetAt('2026-10-07')['current']['prices']);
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

    /** Fiche et liste des clients : « Tarifs » compte les price lists du client, pas les lignes de prix (éléments × versions). */
    public function testClientCountsOnePriceListPerPricedConfiguration(): void
    {
        $other = (new \App\Entity\TypeVenteProduit())->setLibelle('Transport démo');
        $this->em->persist($other); $this->em->flush();
        foreach (['2026-03-01', '2027-01-01'] as $date) {
            $this->price($date, '1.20');
            $this->em->persist((new PriceList())->setConfigurationProduction($this->data['configuration'])->setTypeVenteProduit($other)->setTarifUnitaire('0.03')->setDateDebutValidite(new \DateTimeImmutable($date)));
        }
        $this->em->flush();
        $counts = self::getContainer()->get(\App\Repository\ClientRepository::class)->businessCounts($this->data['client']);
        self::assertSame(1, (int) $counts['tarifs']);
    }

    /** Tableau de bord : une configuration compte comme tarif actif dès que sa price list a un tarif en vigueur. */
    public function testDashboardCountsConfigurationsWithPriceInForce(): void
    {
        $repo = self::getContainer()->get(PriceListRepository::class); $date = new \DateTimeImmutable('2026-10-07');
        $before = $repo->countInForce($date);
        $this->price('2027-01-01', '0.41');
        self::assertSame($before, $repo->countInForce($date), 'Un tarif à venir ne compte pas.');
        $this->price('2026-09-01', '0.35');
        self::assertSame($before + 1, $repo->countInForce($date));
    }
}
