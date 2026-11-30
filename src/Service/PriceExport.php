<?php

namespace App\Service;

use App\Entity\{Client, ConfigurationProduction, PalierProduction, Site, TypeBusiness, TypeOf, TypeProduit, TypeVenteProduit};
use App\Enum\ModeTypeVente;
use Doctrine\ORM\EntityManagerInterface;
use OpenSpout\Common\Entity\{Cell, Row};
use OpenSpout\Common\Entity\Style\{Border, BorderName, BorderPart, BorderStyle, BorderWidth, CellAlignment, CellVerticalAlignment, Style};
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\{Options, Writer};
use OpenSpout\Writer\XLSX\Entity\SheetView;

/**
 * Export Excel des tarifs : une ligne par tarif (version datée d’une price list), filtrée par
 * client, produit, types, type d’OF, site, palier, par statut et par période.
 * Les saisies corrigées ne s’exportent pas : elles ne se sont jamais appliquées après leur correction.
 *
 * Statuts (cases à cocher, au moins une ; « En vigueur » par défaut), toujours par rapport à aujourd’hui :
 * en vigueur (appliqué aujourd’hui), à venir (commence plus tard), terminé (remplacé par un tarif plus récent).
 * Période facultative : « depuis le … » ou « du … au … » : les tarifs appliqués sur ces dates, même commencés avant.
 */
class PriceExport
{
    /** Statuts à cocher, dans l’ordre d’affichage : clé => [libellé de la case, statut d’une ligne]. */
    public const STATUSES = ['vigueur' => ['En vigueur', 'En vigueur'], 'futur' => ['À venir', 'À venir'], 'termine' => ['Terminés', 'Terminé']];
    /** Dates : depuis une date, ou une période du … au … (sans date saisie : aucune limite). Clé => libellé. */
    public const PERIODS = ['depuis' => 'Depuis', 'entre' => 'Période'];
    /** Filtres de configuration : nom du paramètre => chemin DQL de l’identifiant. */
    public const FILTERS = ['client' => 'cl.id', 'type_produit' => 'tp.id', 'type_business' => 'tb.id', 'type_of' => 'tof.id', 'site' => 'st.id', 'palier' => 'pal.id'];

    /** Colonnes du tableau, toutes affichées par défaut et décochables : clé => libellé. */
    public const BASE = ['reference' => 'Référence', 'designation' => 'Désignation', 'client' => 'Client', 'type_of' => 'Type d’OF',
        'palier' => 'Palier de production', 'debut' => 'Début', 'fin' => 'Fin', 'statut' => 'Statut',
        'pv_unitaire' => 'Prix de vente unitaire', 'pv_global' => 'Prix de vente global'];

    public function __construct(private EntityManagerInterface $em, private PriceSheets $sheets, private PriceResolver $resolver) {}

    /**
     * @param array<string, string> $filters valeurs de FILTERS, plus la période : « periode », « du », « au »
     * @param list<string>          $statuses clés de STATUSES
     *
     * @return array{elements: list<array{label: string, mode: ModeTypeVente}>, rows: list<array>, configurations: int}
     */
    public function rows(array $filters, array $statuses): array
    {
        [$from, $until] = self::period($filters);
        $kept = array_map(fn (string $key) => self::STATUSES[$key][1], array_intersect(array_keys(self::STATUSES), $statuses));
        $configurations = $this->configurations($filters);
        // Statuts par rapport à aujourd’hui.
        $sheets = $this->sheets->forConfigurations($configurations);
        // Tous les éléments du prix du référentiel ; « count » : nombre de tarifs filtrés qui ont une valeur pour cet élément.
        $rows = $elements = [];
        foreach ($this->em->getRepository(TypeVenteProduit::class)->findAll() as $type) {
            $elements[$type->getLibelle()] = ['id' => $type->getId(), 'label' => $type->getLibelle(), 'mode' => $type->getMode() ?? ModeTypeVente::Unitaire, 'count' => 0];
        }
        foreach ($configurations as $configuration) {
            $sheet = $sheets[$configuration->getId()];
            foreach ($sheet['versions'] as $version) {
                $status = match ($version['status']) { 'Actif' => 'En vigueur', 'Historique' => 'Terminé', default => $version['status'] };
                // Statut coché, et appliqué sur la période : il finit au début ou après (ou n’a pas de fin), commence avant la fin.
                if (!\in_array($status, $kept, true)
                    || (null !== $from && null !== $version['until'] && $version['until'] < $from)
                    || (null !== $until && $version['date'] > $until)) {
                    continue;
                }
                $amounts = [];
                foreach ($version['lines'] as $line) {
                    $type = $line['price']->getTypeVenteProduit();
                    $elements[$type->getLibelle()] = ['id' => $type->getId(), 'label' => $type->getLibelle(), 'mode' => $line['mode'], 'count' => ($elements[$type->getLibelle()]['count'] ?? 0) + 1];
                    $amounts[$type->getLibelle()] = $line['price']->getTarifUnitaire();
                }
                $rows[] = ['configuration' => $configuration, 'version' => $version, 'amounts' => $amounts, 'status' => $status];
            }
        }
        // Colonnes des éléments du prix : Fabrication (au palier), puis unitaires, puis globaux, par ordre alphabétique.
        uasort($elements, fn (array $a, array $b) => [self::rank($a['mode']), mb_strtolower($a['label'])] <=> [self::rank($b['mode']), mb_strtolower($b['label'])]);

        return ['elements' => array_values($elements), 'rows' => $rows, 'configurations' => count(array_unique(array_map(fn (array $r) => $r['configuration']->getId(), $rows)))];
    }

    /**
     * Colonnes à choisir (panneau de la page d'export) : colonnes du tableau, puis un élément du prix par colonne,
     * pour la facturation. Les informations du palier (site, quantités, pertes) sont dans la colonne « Palier de production ».
     *
     * @return array<string, array{label: string, group: string, element?: string}>
     */
    public function columns(array $elements): array
    {
        $columns = [];
        foreach (self::BASE as $key => $label) {
            $columns[$key] = ['label' => $label, 'group' => 'Colonnes du tableau'];
        }
        foreach ($elements as $element) {
            $columns['e'.$element['id']] = ['label' => $element['label'].' ('.self::modeLabel($element['mode']).')', 'group' => 'Éléments du prix', 'element' => $element['label'], 'count' => $element['count'], 'empty' => 0 === $element['count']];
        }

        return $columns;
    }

    /**
     * Sans choix de l'utilisateur : les colonnes du tableau et les éléments du prix qui ont au moins une valeur
     * dans les tarifs filtrés ; on décoche ce qui ne sert pas. Les éléments vides restent proposés, non cochés.
     */
    public static function defaultSelection(array $columns): array
    {
        return array_keys(array_filter($columns, fn (array $column) => !($column['empty'] ?? false)));
    }

    /** Montant d'un élément du prix pour une ligne (null si l'élément n'y figure pas). */
    public static function elementValue(array $column, array $row): ?float
    {
        return self::number($row['amounts'][$column['element']] ?? null);
    }

    /**
     * Aperçu : valeurs affichées des colonnes à ajouter, ligne par ligne (toutes calculées : on coche et décoche sans recharger).
     *
     * @return list<array<string, string>>
     */
    public static function previewCells(array $rows, array $columns): array
    {
        return array_map(function (array $row) use ($columns) {
            $cells = [];
            foreach ($columns as $key => $column) {
                if (isset($column['element'])) {
                    $v = self::elementValue($column, $row);
                    $cells[$key] = null === $v ? '—' : preg_replace('/(,\d\d\d*?)0+$/', '$1', number_format($v, 3, ',', ' ')).' €';
                }
            }
            return $cells;
        }, $rows);
    }

    /**
     * Écrit le classeur Excel dans un fichier temporaire et renvoie son chemin.
     * Mêmes colonnes que l'aperçu : celles cochées dans le panneau, colonnes du tableau puis éléments du prix.
     * Présentation : critères en première ligne, en-têtes colorés figés avec filtres Excel,
     * largeurs de colonnes calculées sur le contenu, montants à 3 décimales, prix de vente en gras.
     *
     * @param list<string> $chosen   statuts cochés (clés de STATUSES)
     * @param list<string> $selected clés des colonnes cochées (colonnes du tableau par défaut)
     */
    public function xlsx(array $export, array $filters, array $chosen, ?array $selected = null): string
    {
        $font = ['fontName' => 'Calibri', 'fontSize' => 11];
        $line = new Border(...array_map(fn (BorderName $n) => new BorderPart($n, 'FFD0D7E2', BorderWidth::THIN, BorderStyle::SOLID), BorderName::cases()));
        $style = fn (array $more = []) => new Style(...$font + ['border' => $line, 'cellVerticalAlignment' => CellVerticalAlignment::CENTER] + $more);
        $text = $style();
        $center = $style(['cellAlignment' => CellAlignment::CENTER]);
        $day = $style(['format' => 'dd/mm/yyyy', 'cellAlignment' => CellAlignment::CENTER]);
        $amount = $style(['format' => '#,##0.000']);
        $total = $style(['format' => '#,##0.000', 'fontBold' => true, 'backgroundColor' => 'FFEAF3FA']);
        $statuses = ['En vigueur' => $style(['cellAlignment' => CellAlignment::CENTER, 'fontBold' => true, 'fontColor' => 'FF1E7B34']),
            'À venir' => $style(['cellAlignment' => CellAlignment::CENTER, 'fontColor' => 'FF1F6FB2']),
            'Terminé' => $style(['cellAlignment' => CellAlignment::CENTER, 'fontItalic' => true, 'fontColor' => 'FF7F7F7F'])];
        $header = $style(['fontBold' => true, 'fontColor' => 'FFFFFFFF', 'backgroundColor' => 'FF1F4E79', 'shouldWrapText' => true, 'cellAlignment' => CellAlignment::CENTER]);

        $selected ??= self::defaultSelection($this->columns($export['elements']));
        // Colonnes du tableau (comme l'aperçu) : en-tête, style, valeur d'une ligne, largeur minimale ; seulement celles cochées.
        $base = [
            'reference' => ['Référence', $text, fn ($r) => $r['configuration']->getProduit()->getReference(), 16],
            'designation' => ['Désignation', $text, fn ($r) => $r['configuration']->getProduit()->getDesignation(), 30],
            'client' => ['Client', $text, fn ($r) => (string) $r['configuration']->getProduit()->getClient(), 26],
            'type_of' => ['Type d’OF', $text, fn ($r) => (string) $r['configuration']->getTypeOf(), 18],
            'palier' => ["Palier de\nproduction", $text, fn ($r) => (string) $r['configuration']->getPalierProduction(), 34],
            'debut' => ["Début de\nvalidité", $day, fn ($r) => $r['version']['date'], 8],
            'fin' => ["Fin de\nvalidité", $day, fn ($r) => $r['version']['until'], 8],
            'statut' => ['Statut', $center, fn ($r) => $r['status'], 8],
            'pv_unitaire' => ["Prix de vente\nunitaire", $total, fn ($r) => self::number($r['version']['total']), 8],
            'pv_global' => ["Prix de vente\nglobal", $total, fn ($r) => self::number($r['version']['totalGlobal']), 8],
        ];
        $columns = array_values(array_intersect_key($base, array_flip($selected)));
        // Puis les éléments du prix cochés, dans l'ordre du panneau.
        foreach ($this->columns($export['elements']) as $key => $column) {
            if (isset($column['element']) && \in_array($key, $selected, true)) {
                $columns[] = [preg_replace('/ \(/', "\n(", $column['label'], 1), $amount, fn ($r) => self::elementValue($column, $r), 8];
            }
        }
        // Rien de coché : au moins la référence.
        $columns = $columns ?: [$base['reference']];

        // Largeur de chaque colonne : la plus longue ligne de l’en-tête (plus la flèche de filtre) ou valeur affichée, bornée.
        $options = new Options(new Style(...$font));
        foreach ($columns as $i => [$title, $cellStyle, $value, $minimum]) {
            $length = max(array_map('mb_strlen', explode("\n", $title))) + 3;
            foreach ($export['rows'] as $row) {
                $v = $value($row);
                $shown = match (true) { $v instanceof \DateTimeInterface => 10, \is_float($v) || \is_int($v) => mb_strlen(number_format($v, 3, ',', ' ')), default => mb_strlen((string) $v) };
                $length = max($length, $shown);
            }
            $options->setColumnWidth(min(45, max($minimum, $length + 2)), $i + 1);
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

        $writer->addRow(new Row([Cell::fromValue(implode(' — ', $this->describe($filters, $chosen)).' — édité le '.$this->resolver->today()->format('d/m/Y'), new Style(...$font + ['fontItalic' => true, 'fontColor' => 'FF5B6B7F']))], 18));
        $writer->addRow(new Row(array_map(fn (array $c) => Cell::fromValue($c[0], $header), $columns), 32));
        foreach (array_values($export['rows']) as $index => $row) {
            // Une ligne sur deux en bleu clair pour suivre chaque ligne ; les prix de vente, un ton plus soutenu.
            $striped = 1 === $index % 2;
            $writer->addRow(new Row(array_map(function (array $c) use ($row, $total, $striped, $statuses) {
                $v = $c[2]($row);
                $cellStyle = $c[1];
                if ('Statut' === $c[0]) { $cellStyle = $statuses[$v] ?? $cellStyle; }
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
    public function fileName(array $filters, array $statuses): array
    {
        $parts = $this->describe($filters, $statuses, '-');
        $name = trim(mb_substr(preg_replace('#[\\\\/:*?"<>|]+#', ' ', implode(' - ', $parts)), 0, 120)).'.xlsx';
        $fallback = preg_replace('/[^A-Za-z0-9 ._()-]+/', '', (string) (new \Symfony\Component\String\UnicodeString($name))->ascii()) ?: 'tarifs.xlsx';

        return [$name, $fallback];
    }

    /**
     * Statuts, période et filtres choisis, en clair : « Tarifs en vigueur et à venir au 27/11/2026 »,
     * « Tarifs terminés du 01/01/2025 au 31/12/2025 », « Client A », « Soin »…
     */
    private function describe(array $filters, array $statuses, string $separator = '/'): array
    {
        $format = 'd'.$separator.'m'.$separator.'Y';
        $labels = array_map(fn (string $key) => mb_strtolower(self::STATUSES[$key][0]), array_values(array_intersect(array_keys(self::STATUSES), $statuses)));
        $last = array_pop($labels);
        [$from, $until] = self::period($filters);
        $parts = ['Tarifs '.($labels ? implode(', ', $labels).' et ' : '').$last.' '.match (true) {
            null !== $from && null !== $until => 'du '.$from->format($format).' au '.$until->format($format),
            null !== $from => 'depuis le '.$from->format($format),
            default => 'au '.$this->resolver->today()->format($format),
        }];
        $classes = ['client' => Client::class, 'type_produit' => TypeProduit::class, 'type_business' => TypeBusiness::class, 'type_of' => TypeOf::class, 'site' => Site::class, 'palier' => PalierProduction::class];
        foreach ($classes as $name => $class) {
            if (ctype_digit((string) ($filters[$name] ?? '')) && $entity = $this->em->find($class, (int) $filters[$name])) {
                // Palier : sa quantité suffit (« 10 000 UC ») ; le site a son propre filtre.
                $parts[] = $entity instanceof PalierProduction ? trim(explode('·', (string) $entity)[1] ?? '') : (string) $entity;
            }
        }

        return $parts;
    }

    /** Période choisie : [début, fin], chacun null si absent (« depuis le » : pas de fin). */
    private static function period(array $filters): array
    {
        $from = self::day($filters['du'] ?? '');
        $until = 'entre' === ($filters['periode'] ?? '') ? self::day($filters['au'] ?? '') : null;

        return [$from, null !== $from && null !== $until && $until < $from ? null : $until];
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
            ->join('c.produit', 'p')->join('p.client', 'cl')->join('c.typeOf', 'tof')->join('c.palierProduction', 'pal')
            ->leftJoin('pal.siteProduction', 'st')->leftJoin('p.typeProduit', 'tp')->leftJoin('p.typeBusiness', 'tb')
            ->where('EXISTS (SELECT v.id FROM App\\Entity\\PriceList v WHERE v.configurationProduction = c)');
    }

    private static function day(string $value): ?\DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Paris')) ?: null;
    }

    private static function number(?string $value): ?float
    {
        return null === $value ? null : (float) $value;
    }

    private static function modeLabel(ModeTypeVente $mode): string
    {
        return match ($mode) { ModeTypeVente::Palier => 'au palier', ModeTypeVente::Global => 'global', default => 'unitaire' };
    }

    private static function rank(ModeTypeVente $mode): int
    {
        return match ($mode) { ModeTypeVente::Palier => 0, ModeTypeVente::Global => 2, default => 1 };
    }
}
