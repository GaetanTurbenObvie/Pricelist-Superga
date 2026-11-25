<?php

namespace App\Tests\Service;

use App\Entity\{ConfigurationProduction, PriceList, TypeVenteProduit};
use App\Enum\ModeTypeVente;
use App\Service\PriceSheets;
use PHPUnit\Framework\TestCase;

/**
 * Price list d’une configuration : un tarif = une version complète datée (tous les éléments du prix à une date).
 * Le tarif en vigueur est la dernière version commencée ; aucune date de fin n’est utilisée.
 */
class PriceSheetsTest extends TestCase
{
    private ConfigurationProduction $configuration;
    private TypeVenteProduit $fabrication;
    private TypeVenteProduit $conditionnement;
    private TypeVenteProduit $controle;
    private TypeVenteProduit $transport;
    private TypeVenteProduit $reglage;

    protected function setUp(): void
    {
        $this->configuration = new ConfigurationProduction();
        $this->fabrication = (new TypeVenteProduit())->setLibelle('Fabrication');
        $this->conditionnement = (new TypeVenteProduit())->setLibelle('Conditionnement');
        $this->controle = (new TypeVenteProduit())->setLibelle('Contrôle AC');
        $this->transport = (new TypeVenteProduit())->setLibelle('Transport');
        $this->reglage = (new TypeVenteProduit())->setLibelle('Réglage')->setMode(ModeTypeVente::Global);
    }

    private function price(TypeVenteProduit $type, string $amount, string $date): PriceList
    {
        return (new PriceList())->setConfigurationProduction($this->configuration)->setTypeVenteProduit($type)->setTarifUnitaire($amount)->setDateDebutValidite(new \DateTimeImmutable($date));
    }

    /** Exemple de la réunion : 1,428 + 0,658 + 0,066 = 2,152, sans arrondi intermédiaire. */
    public function testUnitPriceAddsUnitaryElementsExactly(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->fabrication, '1.428', '2026-09-01'),
            $this->price($this->conditionnement, '0.658', '2026-09-01'),
            $this->price($this->controle, '0.066', '2026-09-01'),
        ], new \DateTimeImmutable('2026-11-17'));
        self::assertSame('2.152000', $sheet['current']['total']);
        self::assertSame('2026-09-01', $sheet['current']['date']->format('Y-m-d'));
        self::assertCount(3, $sheet['current']['prices']);
        self::assertNull($sheet['next']);
        self::assertSame([], $sheet['previous']);
    }

    /** Un élément global (par OF) s’ajoute au prix de vente, réparti sur la quantité du pallier : 250 € ÷ 10 000 UC = 0,025 €. */
    public function testGlobalElementIsSpreadOverPallierQuantityAndAddedToUnitPrice(): void
    {
        $this->configuration->setPallierProduction((new \App\Entity\PallierProduction())->setQuantiteConditionnee(10000));
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->reglage, '250', '2026-03-01'),
            $this->price($this->fabrication, '1.20', '2026-03-01'),
        ], new \DateTimeImmutable('2026-11-17'));
        self::assertSame('1.225000', $sheet['current']['total']);
        // Éléments unitaires d’abord, globaux ensuite, avec leur part par unité.
        self::assertSame(['Fabrication', 'Réglage'], array_map(fn (PriceList $p) => $p->getTypeVenteProduit()->getLibelle(), $sheet['current']['prices']));
        self::assertSame(['1.20', '0.025000'], array_column($sheet['current']['lines'], 'perUnit'));
        self::assertTrue($sheet['current']['lines'][1]['global']);
    }

    /** Sans quantité de pallier, un élément global ne peut pas être réparti : il n’entre pas dans le prix. */
    public function testGlobalElementWithoutPallierQuantityIsNotAdded(): void
    {
        $this->configuration->setPallierProduction((new \App\Entity\PallierProduction())->setQuantiteConditionnee(0));
        $sheet = PriceSheets::compose($this->configuration, [$this->price($this->reglage, '250', '2026-03-01'), $this->price($this->fabrication, '1.20', '2026-03-01')], new \DateTimeImmutable('2026-11-17'));
        self::assertSame('1.200000', $sheet['current']['total']);
        self::assertNull($sheet['current']['lines'][1]['perUnit']);
    }

    /** Un tarif à venir ne remplace pas le tarif en vigueur avant sa date ; l’écart est calculé sur le prix de vente unitaire. */
    public function testFuturePriceDoesNotReplaceCurrentBeforeItsDate(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->fabrication, '1.20', '2026-03-01'), $this->price($this->conditionnement, '0.48', '2026-03-01'),
            $this->price($this->fabrication, '1.25', '2027-01-01'), $this->price($this->conditionnement, '0.50', '2027-01-01'),
        ], new \DateTimeImmutable('2026-12-31'));
        self::assertSame('2026-03-01', $sheet['current']['date']->format('Y-m-d'));
        self::assertSame('1.680000', $sheet['current']['total']);
        self::assertSame('2027-01-01', $sheet['next']['date']->format('Y-m-d'));
        self::assertSame('1.750000', $sheet['next']['total']);
        self::assertSame('0.070000', $sheet['nextDifference']);
        self::assertSame('À venir', $sheet['next']['status']);
    }

    /** À sa date de début, le nouveau tarif s’applique et l’ancien passe dans les tarifs précédents, remplacé ce jour-là. */
    public function testOnStartDateNewPriceAppliesAndPreviousBecomesHistory(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->fabrication, '1.20', '2026-03-01'),
            $this->price($this->fabrication, '1.25', '2027-01-01'),
        ], new \DateTimeImmutable('2027-01-01'));
        self::assertSame('2027-01-01', $sheet['current']['date']->format('Y-m-d'));
        self::assertNull($sheet['next']);
        self::assertCount(1, $sheet['previous']);
        self::assertSame('Historique', $sheet['previous'][0]['status']);
        self::assertSame('2027-01-01', $sheet['previous'][0]['replacedOn']->format('Y-m-d'));
    }

    /** Un tarif est complet : un élément absent de la nouvelle version n’en fait plus partie (pas de report de l’ancien montant). */
    public function testElementMissingFromNewVersionIsNoLongerPartOfThePrice(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->fabrication, '0.95', '2025-09-01'), $this->price($this->transport, '0.04', '2025-09-01'),
            $this->price($this->fabrication, '0.98', '2026-09-01'),
        ], new \DateTimeImmutable('2026-11-17'));
        self::assertCount(1, $sheet['current']['prices']);
        self::assertSame('0.980000', $sheet['current']['total']);
        self::assertSame('0.990000', $sheet['previous'][0]['total']);
    }

    public function testPriceListStartingInTheFutureHasNoCurrentPrice(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [$this->price($this->fabrication, '1.00', '2027-01-01')], new \DateTimeImmutable('2026-11-17'));
        self::assertNull($sheet['current']);
        self::assertSame('2027-01-01', $sheet['next']['date']->format('Y-m-d'));
        self::assertNull($sheet['nextDifference']);
        self::assertSame($sheet['next'], $sheet['latest']);
    }

    public function testEmptyPriceList(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [], new \DateTimeImmutable('2026-11-17'));
        self::assertNull($sheet['current']);
        self::assertNull($sheet['latest']);
        self::assertSame([], $sheet['versions']);
    }
}
