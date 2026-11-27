<?php

namespace App\Tests\Form;

use App\Entity\{PallierProduction, TypeOf, TypeVenteProduit};
use App\Enum\ModeTypeVente;
use App\Form\{PallierProductionType, TypeOfType, TypeVenteProduitType};
use App\Tests\Support\PostgresqlData;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * Vérifie la liaison des formulaires aux entités et les représentations des données saisies.
 */
class EntityFormsTest extends KernelTestCase
{
    use PostgresqlData;

    /** Le site vient du référentiel en base : test ignoré si PostgreSQL est indisponible, comme les autres tests de données. */
    public function testPallierFormHandlesDecimalsAndRejectsNegativeQuantity(): void
    {
        self::bootKernel();
        $this->prepareData();
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        $pallier = new PallierProduction();
        self::assertSame('UC', $pallier->getUniteConditionnement(), 'UC, seule unité de conditionnement, est proposée d’office.');
        $form = $factory->create(PallierProductionType::class, $pallier, ['csrf_protection' => false]);
        $form->submit(['siteProduction' => (string) $this->data['site']->getId(), 'quantiteConditionnee' => 2000, 'uniteConditionnement' => 'UC', 'volumeFabrique' => '25.5', 'uniteFabrication' => 'KG', 'pourcentageDePertes' => '3.5']);
        self::assertTrue($form->isValid(), (string) $form->getErrors(true)); self::assertSame(2000, $pallier->getQuantiteConditionnee()); self::assertSame('25.5', $pallier->getVolumeFabrique());
        self::assertSame($this->data['site'], $pallier->getSiteProduction()); self::assertSame('UC', $pallier->getUniteConditionnement()); self::assertSame('KG', $pallier->getUniteFabrication()); self::assertSame('3.5', $pallier->getPourcentageDePertes());
        // Site manquant, unités retirées (Palette, T) et valeurs négatives refusés.
        $form = $factory->create(PallierProductionType::class, new PallierProduction(), ['csrf_protection' => false]);
        $form->submit(['siteProduction' => '', 'quantiteConditionnee' => -1, 'uniteConditionnement' => 'Palette', 'volumeFabrique' => '', 'uniteFabrication' => 'T', 'pourcentageDePertes' => '-1']); self::assertFalse($form->isValid());
        foreach (['siteProduction', 'quantiteConditionnee', 'uniteConditionnement', 'uniteFabrication', 'pourcentageDePertes'] as $field) { self::assertGreaterThan(0, count($form->get($field)->getErrors()), $field); }
    }

    /** 0 refusé là où il n’a pas de sens (quantité, volume, montant), accepté pour les pertes (aucune perte). */
    public function testZeroIsRefusedForQuantityVolumeAndAmountButAllowedForLosses(): void
    {
        self::bootKernel();
        $validator = self::getContainer()->get('validator');
        $pallier = (new PallierProduction())->setQuantiteConditionnee(0)->setVolumeFabrique('0')->setPourcentageDePertes('0');
        $fields = array_map(fn ($v) => $v->getPropertyPath(), iterator_to_array($validator->validateProperty($pallier, 'quantiteConditionnee')));
        self::assertSame(['quantiteConditionnee'], $fields);
        self::assertCount(1, $validator->validateProperty($pallier, 'volumeFabrique'));
        self::assertCount(0, $validator->validateProperty($pallier, 'pourcentageDePertes'));
        self::assertCount(0, $validator->validateProperty($pallier->setQuantiteConditionnee(1), 'quantiteConditionnee'));
        $line = new \App\Form\Model\PriceLineDraft(); $line->montant = '0';
        self::assertCount(1, $validator->validateProperty($line, 'montant'));
        self::assertCount(1, $validator->validateProperty((new \App\Entity\PriceList())->setTarifUnitaire('0'), 'tarifUnitaire'));
    }

    public function testSaleTypeFormOffersUnitaryAndGlobalModes(): void
    {
        self::bootKernel();
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        $type = new TypeVenteProduit();
        $form = $factory->create(TypeVenteProduitType::class, $type, ['csrf_protection' => false]);
        // Le mode palier est réservé à la Fabrication figée : il n’est pas proposé.
        self::assertSame(['Unitaire', 'Global'], array_map(fn ($choice) => $choice->value, $form->get('mode')->getConfig()->getOption('choices')));
        $form->submit(['libelle' => 'Réglage formulaire', 'mode' => 'Global', 'description' => '']);
        self::assertTrue($form->isValid()); self::assertSame(ModeTypeVente::Global, $type->getMode());
    }

    public function testReferenceFormAllowsEmptyDescriptionAndRejectsBlankLabel(): void
    {
        self::bootKernel();
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        $reference = new TypeOf();
        $form = $factory->create(TypeOfType::class, $reference, ['csrf_protection' => false]);
        $form->submit(['libelle' => 'Fabrication', 'description' => '']);
        self::assertTrue($form->isValid()); self::assertNull($reference->getDescription());
        $form = $factory->create(TypeOfType::class, new TypeOf(), ['csrf_protection' => false]);
        $form->submit(['libelle' => '', 'description' => '']); self::assertFalse($form->isValid());
    }
}
