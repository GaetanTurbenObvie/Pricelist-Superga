<?php

namespace App\Entity;

use App\Enum\{ProductType, BusinessType};
use App\Repository\TypeOfRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Type d’ordre de fabrication utilisé par les configurations de production.
 * Référentiel administrable ; ReferenceManager refuse la suppression d’une valeur utilisée.
 */
#[ORM\Entity(repositoryClass: TypeOfRepository::class)]
#[ORM\Table(name: 'type_of')]
class TypeOf
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_type_of')]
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

    public function __toString(): string
    {
        return $this->libelle;
    }
}

