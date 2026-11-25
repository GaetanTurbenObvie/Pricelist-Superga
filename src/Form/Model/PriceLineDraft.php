<?php

namespace App\Form\Model;

use App\Entity\TypeVenteProduit;
use Symfony\Component\Validator\Constraints as Assert;

/** Un élément du prix dans une saisie : type de vente et montant. */
class PriceLineDraft
{
    #[Assert\NotNull(message: 'Choisissez un type de vente.')]
    public ?TypeVenteProduit $type = null;

    #[Assert\NotBlank(message: 'Indiquez le montant.')]
    #[Assert\Positive(message: 'Le montant doit être supérieur à 0 : un élément sans coût ne figure pas dans le tarif.')]
    #[Assert\Regex(pattern: '/^\d+(\.\d{1,3})?$/', message: 'Le montant accepte au plus 3 décimales.')]
    public ?string $montant = null;

    public static function of(TypeVenteProduit $type, ?string $montant = null): self
    {
        $line = new self();
        $line->type = $type;
        // Montant repris sans les zéros de stockage : « 0.980000 » devient « 0.98 ».
        $line->montant = null === $montant || !str_contains($montant, '.') ? $montant : rtrim(rtrim($montant, '0'), '.');
        return $line;
    }
}
