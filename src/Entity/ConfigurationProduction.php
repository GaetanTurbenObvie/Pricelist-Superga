<?php

namespace App\Entity;

use App\Repository\ConfigurationProductionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Déclinaison de fabrication d’un produit : type d’OF et pallier.
 * Le site, les unités et le pourcentage de pertes sont portés par le pallier.
 * Une configuration peut porter plusieurs combinaisons tarifaires et leurs versions.
 */
#[ORM\Entity(repositoryClass: ConfigurationProductionRepository::class)]
#[ORM\Table(name: 'configuration_production')]
class ConfigurationProduction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_configuration')]
    private ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\ManyToOne(targetEntity: Produit::class)]
    #[ORM\JoinColumn(name: 'produit', referencedColumnName: 'id_produit', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Produit $produit = null;

    public function getProduit(): ?Produit
    {
        return $this->produit;
    }
    public function setProduit(?Produit $value): self
    {
        $this->produit = $value;
        return $this;
    }

    #[ORM\ManyToOne(targetEntity: TypeOf::class)]
    #[ORM\JoinColumn(name: 'type_of', referencedColumnName: 'id_type_of', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?TypeOf $typeOf = null;

    public function getTypeOf(): ?TypeOf
    {
        return $this->typeOf;
    }
    public function setTypeOf(?TypeOf $value): self
    {
        $this->typeOf = $value;
        return $this;
    }

    #[ORM\ManyToOne(targetEntity: PallierProduction::class)]
    #[ORM\JoinColumn(name: 'pallier_production', referencedColumnName: 'id_pallier', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?PallierProduction $pallierProduction = null;

    public function getPallierProduction(): ?PallierProduction
    {
        return $this->pallierProduction;
    }
    public function setPallierProduction(?PallierProduction $value): self
    {
        $this->pallierProduction = $value;
        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->produit.' — '.$this->typeOf.' — '.$this->pallierProduction;
    }
}
