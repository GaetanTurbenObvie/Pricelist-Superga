<?php

namespace App\Form\Model;

use App\Entity\{ConfigurationProduction, PriceList};
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Saisie d’une price list : une configuration, une date d’effet commune et plusieurs éléments du prix
 * (type de vente + montant). Chaque élément devient une version datée de PriceList.
 */
class PriceListDraft
{
    #[Assert\NotNull(message: 'Choisissez une configuration.')]
    public ?ConfigurationProduction $configuration = null;

    #[Assert\NotNull(message: 'Indiquez la date de début de validité.')]
    public ?\DateTimeImmutable $dateDebutValidite = null;

    /** Saisie de correction du tarif en vigueur : numéro de correction (fixé par le contrôleur). */
    public int $correction = 0;

    /** Date et heure de la saisie ; pour une correction, la même que le marquage de la saisie erronée (fixée par le contrôleur). */
    public ?\DateTimeImmutable $saisiLe = null;

    /** @var list<PriceLineDraft> */
    #[Assert\Count(min: 1, minMessage: 'Ajoutez au moins un élément du prix.')]
    #[Assert\Valid]
    public array $lines = [];

    /** Un même type de vente ne peut figurer qu’une fois dans une saisie. */
    #[Assert\Callback]
    public function validateDistinctTypes(ExecutionContextInterface $context): void
    {
        $seen = [];
        foreach ($this->lines as $index => $line) {
            if (null === $line->type) { continue; }
            if (isset($seen[$line->type->getId()])) {
                $context->buildViolation('Ce type de vente figure déjà plus haut.')->atPath('lines['.$index.'].type')->addViolation();
            }
            $seen[$line->type->getId()] = true;
        }
    }

    /** @return list<PriceList> une version par élément saisi, toutes avec la même date de saisie */
    public function toPrices(): array
    {
        $saisiLe = $this->saisiLe ?? new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
        return array_map(fn (PriceLineDraft $line) => (new PriceList())->setConfigurationProduction($this->configuration)
            ->setTypeVenteProduit($line->type)->setTarifUnitaire($line->montant)->setDateDebutValidite($this->dateDebutValidite)
            ->setCorrection($this->correction)->setSaisiLe($saisiLe), array_values($this->lines));
    }
}
