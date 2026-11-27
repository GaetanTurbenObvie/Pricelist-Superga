<?php

namespace App\Entity;

use App\Enum\ModeTypeVente;
use App\Repository\TypeVenteProduitRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Type de vente : un élément qui constitue le prix de vente (fabrication, conditionnement, contrôle AC, transport…).
 * Revue du sprint 3 : « Fabrication » (mode palier, coût au palier de production) et « Conditionnement » (unitaire)
 * sont figés par l’application ; tous les autres sont des frais annexes créés par les utilisateurs, unitaires ou globaux.
 * Libellé unique sans tenir compte de la casse ni des accents : pas deux « Fabrication ».
 * Un tarif associe une configuration à un type de vente ; ReferenceManager refuse la suppression d’une valeur utilisée ou figée.
 */
#[ORM\Entity(repositoryClass: TypeVenteProduitRepository::class)]
#[ORM\Table(name: 'type_vente_produit')]
#[ORM\UniqueConstraint(name: 'uniq_type_vente_libelle', columns: ['libelle'])]
#[UniqueEntity(fields: ['libelle'], repositoryMethod: 'findSameLibelle', message: 'Ce type de vente existe déjà.')]
class TypeVenteProduit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_type_vente')]
    private ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\Column(name: 'libelle', type: 'string', length: 255, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $libelle = '';

    public function getLibelle(): string
    {
        return $this->libelle;
    }
    public function setLibelle(string $value): self
    {
        // Espaces superflus retirés : « Contrôle  AC » et « Contrôle AC » désignent le même type.
        $this->libelle = trim(preg_replace('/\s+/u', ' ', $value));
        return $this;
    }

    #[ORM\Column(name: 'description', type: 'text', nullable: true)]
    private ?string $description = null;

    public function getDescription(): ?string
    {
        return $this->description;
    }
    public function setDescription(?string $value): self
    {
        $this->description = $value;
        return $this;
    }

    #[ORM\Column(name: 'mode', type: 'string', length: 20, nullable: false, enumType: ModeTypeVente::class, options: ['default' => 'Unitaire'])]
    #[Assert\NotNull(message: 'Choisissez si ce type est unitaire ou global.')]
    private ?ModeTypeVente $mode = ModeTypeVente::Unitaire;

    public function getMode(): ?ModeTypeVente
    {
        return $this->mode;
    }
    public function setMode(?ModeTypeVente $value): self
    {
        $this->mode = $value;
        return $this;
    }

    /** Fabrication et Conditionnement : créés par l’application (migration), ni modifiables ni supprimables. */
    #[ORM\Column(name: 'fige', type: 'boolean', nullable: false, options: ['default' => false])]
    private bool $fige = false;

    public function isFige(): bool
    {
        return $this->fige;
    }

    /** Le mode palier n’appartient qu’à la Fabrication figée : un frais annexe est unitaire ou global. */
    #[Assert\Callback]
    public function validateMode(ExecutionContextInterface $context): void
    {
        if (ModeTypeVente::Palier === $this->mode && !$this->fige) {
            $context->buildViolation('Le mode palier est réservé à la Fabrication : choisissez unitaire ou global.')->atPath('mode')->addViolation();
        }
    }

    public function __toString(): string
    {
        return $this->libelle;
    }
}
