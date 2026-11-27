<?php

namespace App\Service;

use App\Entity\{Client, ConfigurationProduction, PallierProduction, Site, TypeBusiness, TypeOf, TypeProduit};
use App\Enum\ModeTypeVente;
use Doctrine\ORM\EntityManagerInterface;
use OpenSpout\Common\Entity\{Cell, Row};
use OpenSpout\Common\Entity\Style\{Border, BorderName, BorderPart, BorderStyle, BorderWidth, CellAlignment, CellVerticalAlignment, Style};
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\{Options, Writer};
use OpenSpout\Writer\XLSX\Entity\SheetView;

/**
 * Export Excel des tarifs : une ligne par tarif (version datée d’une price list), filtrée par
 * client, produit, types, type d’OF, site, palier, et par période.
 * Les saisies corrigées ne s’exportent pas : elles ne se sont jamais appliquées après leur correction.
 *
 * Tarifs exportés (« mode ») :
 * - vigueur : le tarif en vigueur à la date choisie ;
 * - avenir : le tarif en vigueur à la date choisie et les tarifs qui la suivent ;
 * - periode : tous les tarifs appliqués depuis la date choisie (historique compris), et ceux à venir.
 */
class PriceExport
{
    public const MODES = ['vigueur' => 'En vigueur à la date', 'avenir' => 'En vigueur à la date et à venir', 'periode' => 'Tous les tarifs depuis la date (historique compris)'];
    /** Filtres de configuration : nom du paramètre => chemin DQL de l’identifiant. */
    public const FILTERS = ['client' => 'cl.id', 'type_produit' => 'tp.id', 'type_business' => 'tb.id', 'type_of' => 'tof.id', 'site' => 'st.id', 'palier' => 'pal.id'];

    public function __construct(private EntityManagerInterface $em, private PriceSheets $sheets, private PriceResolver $resolver) {}

    /**
     * @param array<string, string> $filters valeurs de FILTERS
     *
     * @return array{elements: list<array{label: string, mode: ModeTypeVente}>, rows: list<array>, configurations: int}
     */
    public function rows(array $filters, string $mode, \DateTimeImmutable $date): array
    {
        $mode = isset(self::MODES[$mode]) ? $mode : 'vigueur';
        $configurations = $this->configurations($filters);
        // Statuts (en vigueur, à venir, historique) : à la date choisie, sauf pour une période où ils restent ceux d’aujourd’hui.
        $sheets = $this->sheets->forConfigurations($configurations, 'periode' === $mode ? null : $date);
        $rows = $elements = [];
        foreach ($configurations as $configuration) {
            $sheet = $sheets[$configuration->getId()];
            $versions = match ($mode) {
                'vigueur' => array_filter([$sheet['current']]),
                'avenir' => array_filter([$sheet['current'], ...$sheet['upcoming']]),
                // Un tarif appliqué depuis la date : il finit à cette date ou après (ou n’a pas encore de fin).
                'periode' => array_filter($sheet['versions'], fn (array $v) => null === $v['until'] || $v['until'] >= $date),
            };
            foreach ($versions as $version) {
                $amounts = [];
                foreach ($version['lines'] as $line) {
                    $type = $line['price']->getTypeVenteProduit();
                    $elements[$type->getLibelle()] = ['label' => $type->getLibelle(), 'mode' => $line['mode']];
                    $amounts[$type->getLibelle()] = $line['price']->getTarifUnitaire();
                }
                $rows[] = ['configuration' => $configuration, 'version' => $version, 'amounts' => $amounts,
                    'status' => match ($version['status']) { 'Actif' => 'En vigueur', default => $version['status'] }];
            }
        }
        // Colonnes des éléments du prix : Fabrication (au palier), puis unitaires, puis globaux, par ordre alphabétique.
        uasort($elements, fn (array $a, array $b) => [self::rank($a['mode']), mb_strtolower($a['label'])] <=> [self::rank($b['mode']), mb_strtolower($b['label'])]);

        return ['elements' => array_values($elements), 'rows' => $rows, 'configurations' => count(array_unique(array_map(fn (array $r) => $r['configuration']->getId(), $rows)))];
    }

    /**
     * Écrit le classeur Excel dans un fichier temporaire et renvoie son chemin.
     * Présentation : critères en première ligne, en-têtes colorés figés avec filtres Excel,
     * largeurs de colonnes calculées sur le contenu, montants à 3 décimales, prix de vente en gras.
     */
    public function xlsx(array $export, array $filters, string $mode, \DateTimeImmutable $date): string
    {
        $font = ['fontName' => 'Calibri', 'fontSize' => 11];
        $line = new Border(...array_map(fn (BorderName $n) => new BorderPart($n, 'FFD0D7E2', BorderWidth::THIN, BorderStyle::SOLID), BorderName::cases()));
        $style = fn (array $more = []) => new Style(...$font + ['border' => $line, 'cellVerticalAlignment' => CellVerticalAlignment::CENTER] + $more);
        $text = $style();
        $center = $style(['cellAlignment' => CellAlignment::CENTER]);
        $integer = $style(['format' => '#,##0']);
        $decimal = $style(['format' => '#,##0.###']);
        $day = $style(['format' => 'dd/mm/yyyy', 'cellAlignment' => CellAlignment::CENTER]);
        $amount = $style(['format' => '#,##0.000']);
        $total = $style(['format' => '#,##0.000', 'fontBold' => true, 'backgroundColor' => 'FFEAF3FA']);
        $header = $style(['fontBold' => true, 'fontColor' => 'FFFFFFFF', 'backgroundColor' => 'FF1F4E79', 'shouldWrapText' => true, 'cellAlignment' => CellAlignment::CENTER]);

        // Colonnes : en-tête, style, valeur d’une ligne. Les en-têtes longs passent sur deux lignes.
        $columns = [
            ['Référence', $text, fn ($r) => $r['configuration']->getProduit()->getReference()],
            ['Désignation', $text, fn ($r) => $r['configuration']->getProduit()->getDesignation()],
            ['Client', $text, fn ($r) => (string) $r['configuration']->getProduit()->getClient()],
            ["Type de\nproduit", $text, fn ($r) => (string) $r['configuration']->getProduit()->getTypeProduit()],
            ["Type de\nbusiness", $text, fn ($r) => (string) $r['configuration']->getProduit()->getTypeBusiness()],
            ['Type d’OF', $text, fn ($r) => (string) $r['configuration']->getTypeOf()],
            ['Site', $text, fn ($r) => (string) $r['configuration']->getPallierProduction()->getSiteProduction()],
            ["Quantité\nconditionnée", $integer, fn ($r) => $r['configuration']->getPallierProduction()->getQuantiteConditionnee()],
            ['Unité', $center, fn ($r) => $r['configuration']->getPallierProduction()->getUniteConditionnement()],
            ["Volume\nfabriqué", $decimal, fn ($r) => self::number($r['configuration']->getPallierProduction()->getVolumeFabrique())],
            ['Unité', $center, fn ($r) => $r['configuration']->getPallierProduction()->getUniteFabrication()],
            ["Pertes\n(%)", $decimal, fn ($r) => self::number($r['configuration']->getPallierProduction()->getPourcentageDePertes())],
            ["Début de\nvalidité", $day, fn ($r) => $r['version']['date']],
            ["Fin de\nvalidité", $day, fn ($r) => $r['version']['until']],
            ['Statut', $center, fn ($r) => $r['status']],
        ];
        foreach ($export['elements'] as $element) {
            $label = $element['label'];
            $columns[] = [$label."\n(".match ($element['mode']) { ModeTypeVente::Palier => 'au palier', ModeTypeVente::Global => 'global', default => 'unitaire' }.')', $amount, fn ($r) => self::number($r['amounts'][$label] ?? null)];
        }
        $columns[] = ["Prix de vente\nunitaire", $total, fn ($r) => self::number($r['version']['total'])];
        $columns[] = ["Prix de vente\nglobal", $total, fn ($r) => self::number($r['version']['totalGlobal'])];

        // Largeur de chaque colonne : la plus longue ligne de l’en-tête (plus la flèche de filtre) ou valeur affichée,
        // avec un minimum pour les textes qui peuvent être longs (référence, désignation, client, types, site).
        $minimum = [16, 30, 26, 16, 24, 18, 18];
        $options = new Options(new Style(...$font));
        foreach ($columns as $i => [$title, $cellStyle, $value]) {
            $length = max(array_map('mb_strlen', explode("\n", $title))) + 3;
            foreach ($export['rows'] as $row) {
                $v = $value($row);
                $shown = match (true) { $v instanceof \DateTimeInterface => 10, \is_float($v) || \is_int($v) => mb_strlen(number_format($v, 3, ',', ' ')), default => mb_strlen((string) $v) };
                $length = max($length, $shown);
            }
            $options->setColumnWidth(min(45, max($minimum[$i] ?? 8, $length + 2)), $i + 1);
        }
        $last = \count($columns) - 1;
        $options->mergeCells(0, 1, $last, 1);

        $path = tempnam(sys_get_temp_dir(), 'tarifs');
        $writer = new Writer($options);
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Tarifs');
        // Critères et en-têtes figés (lignes 1 et 2) ; filtres Excel sur les en-têtes.
        $sheet->setSheetView((new SheetView())->withFreezeRow(3));
        $sheet->setAutoFilter(new AutoFilter(0, 2, $last, 2 + max(1, \count($export['rows']))));

        $writer->addRow(new Row([Cell::fromValue(implode(' — ', $this->describe($filters, $mode, $date)).' — édité le '.$this->resolver->today()->format('d/m/Y'), new Style(...$font + ['fontItalic' => true, 'fontColor' => 'FF5B6B7F']))], 18));
        $writer->addRow(new Row(array_map(fn (array $c) => Cell::fromValue($c[0], $header), $columns), 32));
        foreach (array_values($export['rows']) as $index => $row) {
            // Une ligne sur deux en bleu clair pour suivre chaque ligne ; les prix de vente, un ton plus soutenu.
            $striped = 1 === $index % 2;
            $writer->addRow(new Row(array_map(function (array $c) use ($row, $decimal, $integer, $total, $striped) {
                $v = $c[2]($row);
                // Volume, pertes : sans décimales quand la valeur est entière (« 5 000 » et non « 5 000, »).
                $cellStyle = $c[1] === $decimal && \is_float($v) && floor($v) === $v ? $integer : $c[1];
                if ($striped) {
                    $cellStyle = $cellStyle->withBackgroundColor($cellStyle === $total ? 'FFD3E3F1' : 'FFE8F1FA');
                }
                return Cell::fromValue($v, $cellStyle);
            }, $columns), 16));
        }
        $writer->close();

        return $path;
    }

    /**
     * Nom du fichier : la période, puis les filtres choisis (client, types, type d’OF, site, palier).
     * Ex. « Tarifs en vigueur au 27-11-2026 - Client A - Soin.xlsx ». Renvoie aussi une version ASCII de secours.
     *
     * @return array{string, string}
     */
    public function fileName(array $filters, string $mode, \DateTimeImmutable $date): array
    {
        $parts = $this->describe($filters, $mode, $date, '-');
        $name = trim(mb_substr(preg_replace('#[\\\\/:*?"<>|]+#', ' ', implode(' - ', $parts)), 0, 120)).'.xlsx';
        $fallback = preg_replace('/[^A-Za-z0-9 ._()-]+/', '', (string) (new \Symfony\Component\String\UnicodeString($name))->ascii()) ?: 'tarifs.xlsx';

        return [$name, $fallback];
    }

    /** Période et filtres choisis, en clair : « Tarifs en vigueur au 27/11/2026 », « Client A », « Soin »… */
    private function describe(array $filters, string $mode, \DateTimeImmutable $date, string $separator = '/'): array
    {
        $day = $date->format('d'.$separator.'m'.$separator.'Y');
        $parts = [match ($mode) { 'avenir' => 'Tarifs en vigueur au '.$day.' et à venir', 'periode' => 'Tarifs depuis le '.$day, default => 'Tarifs en vigueur au '.$day }];
        $classes = ['client' => Client::class, 'type_produit' => TypeProduit::class, 'type_business' => TypeBusiness::class, 'type_of' => TypeOf::class, 'site' => Site::class, 'palier' => PallierProduction::class];
        foreach ($classes as $name => $class) {
            if (ctype_digit((string) ($filters[$name] ?? '')) && $entity = $this->em->find($class, (int) $filters[$name])) {
                // Palier : sa quantité suffit (« 10 000 UC ») ; le site a son propre filtre.
                $parts[] = $entity instanceof PallierProduction ? trim(explode('·', (string) $entity)[1] ?? '') : (string) $entity;
            }
        }

        return $parts;
    }

    /** Valeurs des listes de filtres : combinaisons réelles (pour des filtres cohérents entre eux). */
    public function facets(): array
    {
        $rows = $this->baseQuery()->select('cl.id AS client, tp.id AS type_produit, tb.id AS type_business, tof.id AS type_of, st.id AS site, pal.id AS palier')->distinct()->getQuery()->getScalarResult();

        return array_map(fn (array $r) => array_map(fn ($v) => null === $v ? '' : (string) $v, $r), $rows);
    }

    /** @return list<ConfigurationProduction> */
    private function configurations(array $filters): array
    {
        $qb = $this->baseQuery()->select('c', 'p', 'cl', 'tof', 'pal', 'st', 'tp', 'tb')
            ->orderBy('cl.nomClient', 'ASC')->addOrderBy('p.reference', 'ASC')->addOrderBy('tof.libelle', 'ASC')->addOrderBy('pal.quantiteConditionnee', 'ASC')->addOrderBy('c.id', 'ASC');
        foreach (self::FILTERS as $name => $path) {
            if (ctype_digit((string) ($filters[$name] ?? ''))) {
                $qb->andWhere($path.' = :'.$name)->setParameter($name, (int) $filters[$name]);
            }
        }

        return $qb->getQuery()->getResult();
    }

    /** Configurations qui ont une price list, avec tout ce qui sert aux filtres et aux colonnes. */
    private function baseQuery(): \Doctrine\ORM\QueryBuilder
    {
        return $this->em->createQueryBuilder()->from(ConfigurationProduction::class, 'c')
            ->join('c.produit', 'p')->join('p.client', 'cl')->join('c.typeOf', 'tof')->join('c.pallierProduction', 'pal')
            ->leftJoin('pal.siteProduction', 'st')->leftJoin('p.typeProduit', 'tp')->leftJoin('p.typeBusiness', 'tb')
            ->where('EXISTS (SELECT v.id FROM App\\Entity\\PriceList v WHERE v.configurationProduction = c)');
    }

    private static function number(?string $value): ?float
    {
        return null === $value ? null : (float) $value;
    }

    private static function rank(ModeTypeVente $mode): int
    {
        return match ($mode) { ModeTypeVente::Palier => 0, ModeTypeVente::Global => 2, default => 1 };
    }
}
