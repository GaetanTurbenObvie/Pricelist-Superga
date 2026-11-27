<?php

namespace App\Entity;

use App\Repository\ProduitRepository;
use Doctrine\Common\Collections\{ArrayCollection, Collection};
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Produit identifié par une référence unique et rattaché à un client.
 * Type de produit et type de business choisis dans leurs référentiels ; la tolérance reste un décimal exact.
 * Un produit amalgamable possède au moins un amalgame avec un produit du même client.
 */
#[ORM\Entity(repositoryClass: ProduitRepository::class)]
#[ORM\Table(name: 'produit')]
#[UniqueEntity(fields: ['reference'], message: 'Cette référence existe déjà.')]
class Produit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_produit')]
    private ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\ManyToOne(targetEntity: Client::class)]
    #[ORM\JoinColumn(name: 'client', referencedColumnName: 'id_client', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Client $client = null;

    public function getClient(): ?Client
    {
        return $this->client;
    }
    public function setClient(?Client $value): self
    {
        $this->client = $value;
        return $this;
    }

    #[ORM\Column(name: 'reference', type: 'string', length: 255, unique: true, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $reference = '';

    public function getReference(): string
    {
        return $this->reference;
    }
    public function setReference(string $value): self
    {
        $this->reference = $value;
        return $this;
    }

    #[ORM\Column(name: 'designation', type: 'string', length: 255, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $designation = '';

    public function getDesignation(): string
    {
        return $this->designation;
    }
    public function setDesignation(string $value): self
    {
        $this->designation = $value;
        return $this;
    }

    #[ORM\ManyToOne(targetEntity: TypeProduit::class)]
    #[ORM\JoinColumn(name: 'type_produit', referencedColumnName: 'id_type_produit', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?TypeProduit $typeProduit = null;

    public function getTypeProduit(): ?TypeProduit
    {
        return $this->typeProduit;
    }
    public function setTypeProduit(?TypeProduit $value): self
    {
        $this->typeProduit = $value;
        return $this;
    }

    #[ORM\ManyToOne(targetEntity: TypeBusiness::class)]
    #[ORM\JoinColumn(name: 'type_business', referencedColumnName: 'id_type_business', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?TypeBusiness $typeBusiness = null;

    public function getTypeBusiness(): ?TypeBusiness
    {
        return $this->typeBusiness;
    }
    public function setTypeBusiness(?TypeBusiness $value): self
    {
        $this->typeBusiness = $value;
        return $this;
    }

    #[ORM\Column(name: 'tolerance_plus_moins', type: 'decimal', precision: 14, scale: 4, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    // Doctrine conserve les NUMERIC en chaînes pour éviter les approximations des nombres flottants.
    private ?string $tolerancePlusMoins = '0';

    public function getTolerancePlusMoins(): ?string
    {
        return $this->tolerancePlusMoins;
    }
    public function setTolerancePlusMoins(?string $value): self
    {
        $this->tolerancePlusMoins = $value;
        return $this;
    }

    #[ORM\Column(name: 'amalgamable', type: 'boolean', nullable: false, options: ['default' => false])]
    private bool $amalgamable = false;

    public function isAmalgamable(): bool
    {
        return $this->amalgamable;
    }
    public function setAmalgamable(bool $value): self
    {
        $this->amalgamable = $value;
        return $this;
    }

    /**
     * Lignes dont ce produit est la source ; ProductAmalgameManager enregistre aussi la réciproque.
     *
     * @var Collection<int, ProduitAmalgame>
     */
    #[ORM\OneToMany(targetEntity: ProduitAmalgame::class, mappedBy: 'produit')]
    private Collection $amalgames;

    public function __construct()
    {
        $this->amalgames = new ArrayCollection();
    }

    /** @return Collection<int, ProduitAmalgame> */
    public function getAmalgames(): Collection
    {
        return $this->amalgames;
    }

    public function __toString(): string
    {
        return $this->reference.' — '.$this->designation;
    }
}
