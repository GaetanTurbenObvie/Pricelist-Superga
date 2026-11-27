<?php

namespace App\Tests\Service;

use App\Entity\{ConfigurationProduction, PriceList, TypeVenteProduit};
use App\Enum\ModeTypeVente;
use App\Service\PriceSheets;
use PHPUnit\Framework\TestCase;

/**
 * Price list d’une configuration : un tarif = une version complète datée (tous les éléments du prix à une date).
 * Le tarif en vigueur est la dernière version commencée ; aucune date de fin n’est utilisée.
 * Revue du sprint 3 : prix de vente unitaire = éléments unitaires ; prix de vente global = éléments globaux, jamais divisés ;
 * la Fabrication (au palier) n’entre dans aucun des deux.
 */
class PriceSheetsTest extends TestCase
{
    private ConfigurationProduction $configuration;
    private TypeVenteProduit $fabrication;
    private TypeVenteProduit $conditionnement;
    private TypeVenteProduit $controle;
    private TypeVenteProduit $transport;
    private TypeVenteProduit $reglage;
    private TypeVenteProduit $nettoyage;

    protected function setUp(): void
    {
        $this->configuration = new ConfigurationProduction();
        $this->fabrication = (new TypeVenteProduit())->setLibelle('Fabrication')->setMode(ModeTypeVente::Palier);
        $this->conditionnement = (new TypeVenteProduit())->setLibelle('Conditionnement');
        $this->controle = (new TypeVenteProduit())->setLibelle('Contrôle AC');
        $this->transport = (new TypeVenteProduit())->setLibelle('Transport');
        $this->reglage = (new TypeVenteProduit())->setLibelle('Réglage')->setMode(ModeTypeVente::Global);
        $this->nettoyage = (new TypeVenteProduit())->setLibelle('Nettoyage')->setMode(ModeTypeVente::Global);
    }

    private function price(TypeVenteProduit $type, string $amount, string $date): PriceList
    {
        return (new PriceList())->setConfigurationProduction($this->configuration)->setTypeVenteProduit($type)->setTarifUnitaire($amount)->setDateDebutValidite(new \DateTimeImmutable($date));
    }

    /** Exemple de la réunion : 1,428 + 0,658 + 0,066 = 2,152, sans arrondi intermédiaire. */
    public function testUnitPriceAddsUnitaryElementsExactly(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->conditionnement, '1.428', '2026-09-01'),
            $this->price($this->controle, '0.658', '2026-09-01'),
            $this->price($this->transport, '0.066', '2026-09-01'),
        ], new \DateTimeImmutable('2026-11-17'));
        self::assertSame('2.152000', $sheet['current']['total']);
        self::assertNull($sheet['current']['totalGlobal']);
        self::assertSame('2026-09-01', $sheet['current']['date']->format('Y-m-d'));
        self::assertCount(3, $sheet['current']['prices']);
        self::assertNull($sheet['next']);
        self::assertSame([], $sheet['previous']);
    }

    /** Un montant global n’est jamais divisé par la quantité du pallier : il forme le prix de vente global, à côté du prix unitaire. */
    public function testGlobalElementsAreNeverDividedAndFormTheGlobalPrice(): void
    {
        $this->configuration->setPallierProduction((new \App\Entity\PallierProduction())->setQuantiteConditionnee(100000));
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->reglage, '100', '2026-03-01'),
            $this->price($this->transport, '1.20', '2026-03-01'),
            $this->price($this->nettoyage, '250', '2026-03-01'),
        ], new \DateTimeImmutable('2026-11-17'));
        self::assertSame('1.200000', $sheet['current']['total']);
        self::assertSame('350.000000', $sheet['current']['totalGlobal']);
        // Éléments unitaires d’abord, globaux ensuite, par ordre alphabétique.
        self::assertSame(['Transport', 'Nettoyage', 'Réglage'], array_map(fn (PriceList $p) => $p->getTypeVenteProduit()->getLibelle(), $sheet['current']['prices']));
        self::assertSame([ModeTypeVente::Unitaire, ModeTypeVente::Global, ModeTypeVente::Global], array_column($sheet['current']['lines'], 'mode'));
    }

    /** Fabrication au palier : coût pour tout le pallier, affiché en premier, compté ni dans le prix unitaire ni dans le prix global. */
    public function testFabricationAtPalierIsListedButInNeitherPrice(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->conditionnement, '0.48', '2026-03-01'),
            $this->price($this->reglage, '100', '2026-03-01'),
            $this->price($this->fabrication, '5000', '2026-03-01'),
        ], new \DateTimeImmutable('2026-11-17'));
        self::assertSame('Fabrication', $sheet['current']['prices'][0]->getTypeVenteProduit()->getLibelle());
        self::assertSame(ModeTypeVente::Palier, $sheet['current']['lines'][0]['mode']);
        self::assertSame('0.480000', $sheet['current']['total']);
        self::assertSame('100.000000', $sheet['current']['totalGlobal']);
    }

    /** Un tarif sans élément unitaire n’a pas de prix de vente unitaire (et inversement pour le prix global). */
    public function testPricesWithoutTheirElementsAreEmpty(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [$this->price($this->fabrication, '5000', '2026-03-01'), $this->price($this->reglage, '100', '2026-03-01')], new \DateTimeImmutable('2026-11-17'));
        self::assertNull($sheet['current']['total']);
        self::assertSame('100.000000', $sheet['current']['totalGlobal']);
    }

    /** Un tarif à venir ne remplace pas le tarif en vigueur avant sa date ; l’écart est calculé sur le prix de vente unitaire. */
    public function testFuturePriceDoesNotReplaceCurrentBeforeItsDate(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->controle, '1.20', '2026-03-01'), $this->price($this->conditionnement, '0.48', '2026-03-01'),
            $this->price($this->controle, '1.25', '2027-01-01'), $this->price($this->conditionnement, '0.50', '2027-01-01'),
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
            $this->price($this->controle, '1.20', '2026-03-01'),
            $this->price($this->controle, '1.25', '2027-01-01'),
        ], new \DateTimeImmutable('2027-01-01'));
        self::assertSame('2027-01-01', $sheet['current']['date']->format('Y-m-d'));
        self::assertNull($sheet['next']);
        self::assertCount(1, $sheet['previous']);
        self::assertSame('Historique', $sheet['previous'][0]['status']);
        self::assertSame('2027-01-01', $sheet['previous'][0]['replacedOn']->format('Y-m-d'));
    }

    /** Tarif antidaté (prix négocié au 01/02, saisi le 05/02) : il s’applique depuis sa date, l’ancien reste dans l’historique jusqu’à cette date. */
    public function testBackdatedPriceAppliesFromItsDateAndKeepsHistory(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->controle, '1.20', '2026-11-01'),
            $this->price($this->controle, '1.30', '2027-02-01'),
        ], new \DateTimeImmutable('2027-02-05'));
        self::assertSame('2027-02-01', $sheet['current']['date']->format('Y-m-d'));
        self::assertSame('1.300000', $sheet['current']['total']);
        self::assertSame('2026-11-01', $sheet['previous'][0]['date']->format('Y-m-d'));
        self::assertSame('2027-02-01', $sheet['previous'][0]['replacedOn']->format('Y-m-d'));
    }

    /** Correction du tarif en vigueur depuis sa propre date : la dernière correction s’applique, les saisies corrigées restent en historique. */
    public function testCorrectionAtSameDateAppliesAndKeepsCorrectedEntryInHistory(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->controle, '1.10', '2026-09-01'),
            $this->price($this->controle, '1.20', '2026-11-01')->setCorrigeLe(new \DateTimeImmutable('2026-11-20 10:00')),
            $this->price($this->controle, '1.25', '2026-11-01')->setCorrection(1)->setCorrigeLe(new \DateTimeImmutable('2026-11-25 09:30')),
            $this->price($this->controle, '1.30', '2026-11-01')->setCorrection(2),
        ], new \DateTimeImmutable('2026-11-25'));
        self::assertSame('2026-11-01', $sheet['current']['date']->format('Y-m-d'));
        self::assertSame('1.300000', $sheet['current']['total']);
        self::assertSame(2, $sheet['current']['correction']);
        self::assertSame('2026-09-01', $sheet['before']['date']->format('Y-m-d'));
        self::assertCount(2, $sheet['versions']);
        // Tarifs précédents : les saisies corrigées (de la plus récente à la plus ancienne), puis le tarif remplacé.
        self::assertSame(['Corrigé', 'Corrigé', 'Historique'], array_column($sheet['previous'], 'status'));
        self::assertSame(['1.250000', '1.200000', '1.100000'], array_column($sheet['previous'], 'total'));
        self::assertSame('2026-11-25', $sheet['previous'][0]['correctedOn']->format('Y-m-d'));
        self::assertSame('2026-11-20', $sheet['previous'][1]['correctedOn']->format('Y-m-d'));
        self::assertSame('2026-11-01', $sheet['previous'][2]['replacedOn']->format('Y-m-d'));
        // Le prochain « Programmer un tarif » part du tarif corrigé.
        self::assertSame('1.300000', $sheet['latest']['total']);
    }

    /** Erreur de date (saisi au 01/11 au lieu du 15/10, vu le 25/11) : la correction s’applique depuis le 15/10, la saisie du 01/11 reste en historique. */
    public function testCorrectionMovingStartDateBackKeepsCorrectedEntryInHistory(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->controle, '1.10', '2026-09-01'),
            $this->price($this->controle, '1.20', '2026-11-01')->setCorrigeLe(new \DateTimeImmutable('2026-11-25 09:30')),
            $this->price($this->controle, '1.20', '2026-10-15')->setCorrection(1)->setSaisiLe(new \DateTimeImmutable('2026-11-25 09:30')),
        ], new \DateTimeImmutable('2026-11-25'));
        self::assertSame('2026-10-15', $sheet['current']['date']->format('Y-m-d'));
        // La correction est reliée à la saisie erronée du 01/11 ; le tarif précédent est remplacé par une correction, pas en retard.
        self::assertSame(['2026-11-01'], array_map(fn (array $c) => $c['date']->format('Y-m-d'), $sheet['current']['corrects']));
        self::assertTrue($sheet['previous'][1]['replacedByCorrection']);
        self::assertSame(['Corrigé', 'Historique'], array_column($sheet['previous'], 'status'));
        self::assertSame('2026-11-01', $sheet['previous'][0]['date']->format('Y-m-d'));
        // Le tarif précédent, inchangé, s’applique jusqu’au 15/10.
        self::assertSame('2026-10-15', $sheet['previous'][1]['replacedOn']->format('Y-m-d'));
        self::assertSame('1.100000', $sheet['previous'][1]['total']);
    }

    /** Un tarif est complet : un élément absent de la nouvelle version n’en fait plus partie (pas de report de l’ancien montant). */
    public function testElementMissingFromNewVersionIsNoLongerPartOfThePrice(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [
            $this->price($this->controle, '0.95', '2025-09-01'), $this->price($this->transport, '0.04', '2025-09-01'),
            $this->price($this->controle, '0.98', '2026-09-01'),
        ], new \DateTimeImmutable('2026-11-17'));
        self::assertCount(1, $sheet['current']['prices']);
        self::assertSame('0.980000', $sheet['current']['total']);
        self::assertSame('0.990000', $sheet['previous'][0]['total']);
    }

    public function testPriceListStartingInTheFutureHasNoCurrentPrice(): void
    {
        $sheet = PriceSheets::compose($this->configuration, [$this->price($this->controle, '1.00', '2027-01-01')], new \DateTimeImmutable('2026-11-17'));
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
