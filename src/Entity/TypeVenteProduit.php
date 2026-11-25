<?php

namespace App\Entity;

use App\Enum\ModeTypeVente;
use App\Repository\TypeVenteProduitRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Type de vente : un élément qui constitue le prix de vente (fabrication, conditionnement, contrôle AC, transport…).
 * Liste ouverte, alimentée librement dans les référentiels ; chaque type est unitaire ou global.
 * Un tarif associe une configuration à un type de vente ; ReferenceManager refuse la suppression d’une valeur utilisée.
 */
#[ORM\Entity(repositoryClass: TypeVenteProduitRepository::class)]
#[ORM\Table(name: 'type_vente_produit')]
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
        $this->libelle = $value;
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

    public function __toString(): string
    {
        return $this->libelle;
    }
}

