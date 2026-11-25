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
 * Le prix de vente unitaire additionne tous les éléments : un élément unitaire tel quel, un élément global
 * (montant global, ex. réglage) réparti sur la quantité conditionnée du pallier de la configuration
 * (250 € ÷ 10 000 UC = 0,025 € par unité).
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
    public function forConfigurations(array $configurations): array
    {
        $byConfiguration = [];
        foreach ($this->prices->versionsOf($configurations) as $price) {
            $byConfiguration[$price->getConfigurationProduction()->getId()][] = $price;
        }
        $today = $this->resolver->today();
        $sheets = [];
        foreach ($configurations as $configuration) {
            $sheets[$configuration->getId()] = self::compose($configuration, $byConfiguration[$configuration->getId()] ?? [], $today);
        }
        return $sheets;
    }

    /**
     * Calcul pur, sans base : regroupe les prix par date en versions et situe chaque version par rapport au jour donné.
     *
     * @param list<PriceList> $prices tous les prix de la configuration
     *
     * @return array{configuration: ConfigurationProduction, versions: list<array>, current: ?array, upcoming: list<array>, previous: list<array>, next: ?array, latest: ?array}
     */
    public static function compose(ConfigurationProduction $configuration, array $prices, \DateTimeInterface $today): array
    {
        $day = $today->format('Y-m-d');
        $byDate = [];
        foreach ($prices as $price) {
            $byDate[$price->getDateDebutValidite()->format('Y-m-d')][] = $price;
        }
        ksort($byDate);
        $dates = array_keys($byDate);
        // Quantité sur laquelle se répartit un élément global : celle du pallier ; sans quantité, il ne peut pas être réparti.
        $quantity = (int) ($configuration->getPallierProduction()?->getQuantiteConditionnee() ?? 0);
        $versions = [];
        foreach ($dates as $i => $date) {
            $items = $byDate[$date];
            // Éléments unitaires d’abord, puis globaux ; ordre alphabétique dans chaque groupe.
            usort($items, fn (PriceList $a, PriceList $b) => [self::isGlobal($a), mb_strtolower($a->getTypeVenteProduit()->getLibelle())] <=> [self::isGlobal($b), mb_strtolower($b->getTypeVenteProduit()->getLibelle())]);
            $total = null;
            $lines = [];
            foreach ($items as $price) {
                $global = self::isGlobal($price);
                // Part par unité : le montant pour un élément unitaire, montant ÷ quantité du pallier pour un élément global.
                $perUnit = !$global ? (string) $price->getTarifUnitaire() : ($quantity > 0 ? bcdiv((string) $price->getTarifUnitaire(), (string) $quantity, 6) : null);
                if (null !== $perUnit) { $total = bcadd($total ?? '0', $perUnit, 6); }
                $lines[] = ['price' => $price, 'global' => $global, 'perUnit' => $perUnit];
            }
            $versions[] = ['date' => new \DateTimeImmutable($date), 'prices' => $items, 'lines' => $lines, 'total' => $total, 'quantity' => $quantity,
                'globals' => array_values(array_filter($items, self::isGlobal(...))),
                'replacedOn' => isset($dates[$i + 1]) ? new \DateTimeImmutable($dates[$i + 1]) : null];
        }
        $currentIndex = null;
        foreach ($dates as $i => $date) { if ($date <= $day) { $currentIndex = $i; } }
        foreach ($versions as $i => &$version) {
            $version['status'] = $i === $currentIndex ? 'Actif' : ($dates[$i] > $day ? 'À venir' : 'Historique');
        }
        unset($version);
        $current = null === $currentIndex ? null : $versions[$currentIndex];
        $upcoming = array_values(array_filter($versions, fn (array $v) => 'À venir' === $v['status']));
        $next = $upcoming[0] ?? null;
        return ['configuration' => $configuration, 'versions' => $versions, 'current' => $current, 'upcoming' => $upcoming, 'next' => $next,
            // Écart du prochain tarif par rapport au tarif en vigueur (prix de vente unitaire).
            'nextDifference' => $current && $next && null !== $current['total'] && null !== $next['total'] ? bcsub($next['total'], $current['total'], 6) : null,
            'previous' => array_reverse(array_values(array_filter($versions, fn (array $v) => 'Historique' === $v['status']))),
            'latest' => $versions ? $versions[array_key_last($versions)] : null];
    }

    private static function isGlobal(PriceList $price): bool
    {
        return ModeTypeVente::Global === $price->getTypeVenteProduit()->getMode();
    }
}
