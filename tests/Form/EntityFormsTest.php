<?php

namespace App\Tests\Form;

use App\Entity\{PallierProduction, TypeOf};
use App\Form\{PallierProductionType, TypeOfType};
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * Vérifie la liaison des formulaires aux entités et les représentations des données saisies.
 */
class EntityFormsTest extends KernelTestCase
{
    public function testPallierFormHandlesDecimalsAndRejectsNegativeQuantity(): void
    {
        self::bootKernel();
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        $pallier = new PallierProduction();
        $form = $factory->create(PallierProductionType::class, $pallier, ['csrf_protection' => false]);
        $form->submit(['siteProduction' => 'BPS Artois', 'quantiteConditionnee' => 1000, 'uniteConditionnement' => 'UC', 'volumeFabrique' => '25.5', 'uniteFabrication' => 'L', 'pourcentageDePertes' => '3.5']);
        self::assertTrue($form->isValid()); self::assertSame(1000, $pallier->getQuantiteConditionnee()); self::assertSame('25.5', $pallier->getVolumeFabrique());
        self::assertSame('BPS Artois', $pallier->getSiteProduction()); self::assertSame('UC', $pallier->getUniteConditionnement()); self::assertSame('L', $pallier->getUniteFabrication()); self::assertSame('3.5', $pallier->getPourcentageDePertes());
        $form = $factory->create(PallierProductionType::class, new PallierProduction(), ['csrf_protection' => false]);
        $form->submit(['siteProduction' => '', 'quantiteConditionnee' => -1, 'uniteConditionnement' => '', 'volumeFabrique' => '', 'uniteFabrication' => '', 'pourcentageDePertes' => '-1']); self::assertFalse($form->isValid());
        foreach (['siteProduction', 'quantiteConditionnee', 'uniteConditionnement', 'uniteFabrication', 'pourcentageDePertes'] as $field) { self::assertGreaterThan(0, count($form->get($field)->getErrors()), $field); }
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
