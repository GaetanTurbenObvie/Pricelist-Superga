<?php

namespace App\Entity;

use App\Enum\{ProductType, BusinessType};
use App\Repository\PriceListRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Version datée d’un tarif pour une combinaison de configuration et de type de vente.
 * La date d’effet distingue les versions ; le statut est calculé.
 * L’unicité de la combinaison à une date est garantie en base et revérifiée côté serveur.
 */
#[ORM\Entity(repositoryClass: PriceListRepository::class)]
#[ORM\Table(name: 'price_list')]
#[ORM\UniqueConstraint(name: 'uniq_price_combination', columns: ['configuration_production', 'type_vente_produit', 'date_debut_validite'])]
#[UniqueEntity(fields: ['configurationProduction', 'typeVenteProduit', 'dateDebutValidite'], message: 'Un tarif existe déjà pour cette combinaison à cette date.')]
class PriceList
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_price_list')]
    private ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\ManyToOne(targetEntity: ConfigurationProduction::class)]
    #[ORM\JoinColumn(name: 'configuration_production', referencedColumnName: 'id_configuration', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?ConfigurationProduction $configurationProduction = null;

    public function getConfigurationProduction(): ?ConfigurationProduction
    {
        return $this->configurationProduction;
    }
    public function setConfigurationProduction(?ConfigurationProduction $value): self
    {
        $this->configurationProduction = $value;
        return $this;
    }

    #[ORM\ManyToOne(targetEntity: TypeVenteProduit::class)]
    #[ORM\JoinColumn(name: 'type_vente_produit', referencedColumnName: 'id_type_vente', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?TypeVenteProduit $typeVenteProduit = null;

    public function getTypeVenteProduit(): ?TypeVenteProduit
    {
        return $this->typeVenteProduit;
    }
    public function setTypeVenteProduit(?TypeVenteProduit $value): self
    {
        $this->typeVenteProduit = $value;
        return $this;
    }

    #[ORM\Column(name: 'tarif_unitaire', type: 'decimal', precision: 14, scale: 6, nullable: false)]
    #[Assert\NotBlank]
    // Un élément du prix à 0 € n’a pas de sens : on ne le met pas dans le tarif.
    #[Assert\Positive(message: 'Le montant doit être supérieur à 0.')]
    // Doctrine conserve les NUMERIC en chaînes pour éviter les approximations des nombres flottants.
    private ?string $tarifUnitaire = '0';

    public function getTarifUnitaire(): ?string
    {
        return $this->tarifUnitaire;
    }
    public function setTarifUnitaire(?string $value): self
    {
        $this->tarifUnitaire = $value;
        return $this;
    }

    #[ORM\Column(name: 'date_debut_validite', type: 'date_immutable', nullable: false)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $dateDebutValidite = null;

    public function getDateDebutValidite(): ?\DateTimeImmutable
    {
        return $this->dateDebutValidite;
    }
    public function setDateDebutValidite(?\DateTimeImmutable $value): self
    {
        $this->dateDebutValidite = $value;
        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->id;
    }
}
