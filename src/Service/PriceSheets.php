<?php

namespace App\Service;

use App\Entity\{ConfigurationProduction, PriceList};
use App\Enum\ModeTypeVente;
use App\Repository\PriceListRepository;

/**
 * Price list d’une configuration (une seule par configuration), qui évolue par versions datées.
 * Un tarif est une version complète : tous les éléments du prix (types de vente et montants) qui partagent
 * la même date de début de validité, comme une colonne « 2025 » ou « 2026 » de la price list du client.
 * Le tarif en vigueur est la dernière version commencée ; il le reste jusqu’au début de la suivante (aucune date de fin).
 * Le tarif en vigueur peut être corrigé (montants, date de début) : sa saisie corrigée ne s’applique plus et reste en historique.
 * Revue du sprint 3 : deux prix, chacun additionnant les éléments de son mode.
 * - Prix de vente unitaire : les éléments unitaires (Conditionnement et frais annexes unitaires).
 * - Prix de vente global : les éléments globaux (ex. réglage 100 €), à titre d’information ; un montant global
 *   n’est jamais divisé par la quantité du palier (100 € à 51 000 UC comme à 100 000 UC).
 * La Fabrication est au palier (coût au palier de production) : jamais divisée par la quantité, elle entre dans le
 * prix de vente global avec les frais globaux (montants que le client ajoute à son prix unitaire).
 */
class PriceSheets
{
    public function __construct(private PriceListRepository $prices, private PriceResolver $resolver) {}

    public function forConfiguration(ConfigurationProduction $configuration, ?\DateTimeInterface $date = null): array
    {
        return self::compose($configuration, $this->prices->versionsOf([$configuration]), $date ?? $this->resolver->today());
    }

    /**
     * Price lists de plusieurs configurations, en une seule requête.
     *
     * @param list<ConfigurationProduction> $configurations
     *
     * @return array<int, array> indexé par identifiant de configuration
     */
    public function forConfigurations(array $configurations, ?\DateTimeInterface $date = null): array
    {
        $byConfiguration = [];
        foreach ($configurations ? $this->prices->versionsOf($configurations) : [] as $price) {
            $byConfiguration[$price->getConfigurationProduction()->getId()][] = $price;
        }
        $today = $date ?? $this->resolver->today();
        $sheets = [];
        foreach ($configurations as $configuration) {
            $sheets[$configuration->getId()] = self::compose($configuration, $byConfiguration[$configuration->getId()] ?? [], $today);
        }
        return $sheets;
    }

    /**
     * Calcul pur, sans base : regroupe les prix par date en versions et situe chaque version par rapport au jour donné.
     * Les saisies corrigées (« corrigé le … ») ne s’appliquent plus : elles vont dans les tarifs précédents, statut « Corrigé ».
     *
     * @param list<PriceList> $prices tous les prix de la configuration
     *
     * @return array{configuration: ConfigurationProduction, versions: list<array>, corrected: list<array>, current: ?array, before: ?array, upcoming: list<array>, previous: list<array>, next: ?array, latest: ?array}
     */
    public static function compose(ConfigurationProduction $configuration, array $prices, \DateTimeInterface $today): array
    {
        $day = $today->format('Y-m-d');
        $byDate = $correctedRows = [];
        foreach ($prices as $price) {
            $date = $price->getDateDebutValidite()->format('Y-m-d');
            if (null === $price->getCorrigeLe()) { $byDate[$date][] = $price; }
            else { $correctedRows[$date.'#'.$price->getCorrection()][] = $price; }
        }
        ksort($byDate);
        $dates = array_keys($byDate);
        $versions = [];
        foreach ($dates as $i => $date) {
            $next = isset($dates[$i + 1]) ? new \DateTimeImmutable($dates[$i + 1]) : null;
            // Dernier jour d’application (veille du tarif suivant) et date de saisie du tarif qui l’a remplacé.
            // Remplacé par une correction : les messages parlent alors de la saisie erronée, pas d’un retard de saisie.
            $versions[] = self::version($date, $byDate[$date]) + ['replacedOn' => $next, 'until' => $next?->modify('-1 day'),
                'replacedEnteredOn' => $next ? $byDate[$dates[$i + 1]][0]->getSaisiLe() : null,
                'replacedByCorrection' => $next && $byDate[$dates[$i + 1]][0]->getCorrection() > 0];
        }
        $corrected = [];
        foreach ($correctedRows as $key => $items) {
            $corrected[] = self::version(explode('#', $key)[0], $items) + ['status' => 'Corrigé', 'correctedOn' => $items[0]->getCorrigeLe()];
        }
        // Une correction remplace une seule saisie : celle en vigueur à ce moment, marquée « corrigée » au même instant.
        // Si plusieurs corrections tombent dans la même seconde, la saisie enregistrée en dernier est celle qui était en vigueur.
        foreach ($versions as &$version) {
            $at = $version['correction'] > 0 ? $version['enteredOn']?->format('Y-m-d H:i:s') : null;
            $candidates = null === $at ? [] : array_filter($corrected, fn (array $c) => $c['correctedOn']->format('Y-m-d H:i:s') === $at);
            usort($candidates, fn (array $a, array $b) => $b['rowId'] <=> $a['rowId']);
            $version['corrects'] = array_slice($candidates, 0, 1);
        }
        unset($version);
        $currentIndex = null;
        foreach ($dates as $i => $date) { if ($date <= $day) { $currentIndex = $i; } }
        foreach ($versions as $i => &$version) {
            $version['status'] = $i === $currentIndex ? 'Actif' : ($dates[$i] > $day ? 'À venir' : 'Historique');
        }
        unset($version);
        $current = null === $currentIndex ? null : $versions[$currentIndex];
        $upcoming = array_values(array_filter($versions, fn (array $v) => 'À venir' === $v['status']));
        $next = $upcoming[0] ?? null;
        // Tarifs précédents : remplacés et corrigés, du plus récent au plus ancien (date, puis ordre de saisie).
        $previous = [...array_filter($versions, fn (array $v) => 'Historique' === $v['status']), ...$corrected];
        usort($previous, fn (array $a, array $b) => [$b['date'], $b['correction']] <=> [$a['date'], $a['correction']]);
        return ['configuration' => $configuration, 'versions' => $versions, 'corrected' => $corrected, 'current' => $current, 'upcoming' => $upcoming, 'next' => $next,
            // Tarif précédant le tarif en vigueur : une correction ne remonte pas au-delà (lendemain de son début au plus tôt).
            'before' => null !== $currentIndex && $currentIndex > 0 ? $versions[$currentIndex - 1] : null,
            // Écart du prochain tarif par rapport au tarif en vigueur (prix de vente unitaire).
            'nextDifference' => $current && $next && null !== $current['total'] && null !== $next['total'] ? bcsub($next['total'], $current['total'], 6) : null,
            'previous' => $previous,
            'latest' => $versions ? $versions[array_key_last($versions)] : null];
    }

    /**
     * Une version : ses éléments triés et ses deux prix.
     *
     * @param list<PriceList> $items
     */
    private static function version(string $date, array $items): array
    {
        // Fabrication (au palier) d’abord, puis les éléments unitaires, puis les globaux ; ordre alphabétique dans chaque groupe.
        usort($items, fn (PriceList $a, PriceList $b) => [self::rank($a), mb_strtolower($a->getTypeVenteProduit()->getLibelle())] <=> [self::rank($b), mb_strtolower($b->getTypeVenteProduit()->getLibelle())]);
        $total = $totalGlobal = null;
        $lines = [];
        foreach ($items as $price) {
            $mode = $price->getTypeVenteProduit()->getMode() ?? ModeTypeVente::Unitaire;
            if (ModeTypeVente::Unitaire === $mode) { $total = bcadd($total ?? '0', (string) $price->getTarifUnitaire(), 6); }
            if (ModeTypeVente::Global === $mode || ModeTypeVente::Palier === $mode) { $totalGlobal = bcadd($totalGlobal ?? '0', (string) $price->getTarifUnitaire(), 6); }
            $lines[] = ['price' => $price, 'mode' => $mode];
        }
        // correction > 0 : saisie de correction du tarif en vigueur.
        // rowId : ordre d’enregistrement de la saisie (identifiant le plus haut de ses lignes).
        return ['date' => new \DateTimeImmutable($date), 'correction' => $items[0]->getCorrection(), 'rowId' => max(array_map(fn (PriceList $p) => $p->getId() ?? 0, $items)), 'enteredOn' => $items[0]->getSaisiLe(), 'prices' => $items, 'lines' => $lines, 'total' => $total, 'totalGlobal' => $totalGlobal];
    }

    private static function rank(PriceList $price): int
    {
        return match ($price->getTypeVenteProduit()->getMode()) { ModeTypeVente::Palier => 0, ModeTypeVente::Global => 2, default => 1 };
    }
}
