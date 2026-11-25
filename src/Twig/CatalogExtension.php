<?php

namespace App\Twig;

use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Twig\TwigFilter;

/**
 * Adapte les entités et enums aux vues génériques et formate les montants affichés.
 * Le formatage visuel ne doit pas être utilisé pour des calculs ou pour la persistance.
 */
class CatalogExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        // La conversion float est limitée à la présentation, jamais aux calculs ni à la persistance.
        return [
            // Montants : 2 décimales, 3 quand le montant en a une (0,35 ; 1,428 ; 2,00), comme la price list du client.
            new TwigFilter('price_amount', fn ($amount): string => preg_replace('/(,\d\d\d*?)0+$/', '$1', number_format((float) $amount, 3, ',', ' '))),
            // Nombre de décimales fixe, par exemple 0,5 pour une tolérance ou 3,0 pour un pourcentage.
            new TwigFilter('decimal_fr', fn ($value, int $scale = 1): string => null === $value ? '—' : number_format((float) $value, $scale, ',', ' ')),
            // Sans zéros décimaux inutiles : 1 000 ou 2 500,5.
            new TwigFilter('number_fr', fn ($value): string => null === $value ? '—' : rtrim(rtrim(number_format((float) $value, 4, ',', ' '), '0'), ',')),
        ];
    }
    public function __construct(private PropertyAccessorInterface $accessor) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('field_value', $this->field(...)), new TwigFunction('choice_value', fn ($choice) => $choice instanceof \BackedEnum ? $choice->value : (is_object($choice) ? $choice->getId() : $choice)), new TwigFunction('choice_label', fn ($choice) => $choice instanceof \BackedEnum ? $choice->value : (string) $choice)];
    }

    public function field(object $item, string $path): string
    {
        $value = $this->accessor->getValue($item, $path);
        if (null === $value) {
            return '—';
        }
        // Formats d’affichage des colonnes numériques : pourcentages à 0,1 près, quantités sans zéros inutiles.
        $property = substr(strrchr('.'.$path, '.'), 1);
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            in_array($property, ['tolerancePlusMoins', 'pourcentageDePertes'], true) => number_format((float) $value, 1, ',', ' '),
            in_array($property, ['quantiteConditionnee', 'volumeFabrique'], true) => rtrim(rtrim(number_format((float) $value, 4, ',', ' '), '0'), ','),
            default => (string) $value,
        };
    }
}
