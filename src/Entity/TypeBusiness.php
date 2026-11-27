<?php

namespace App\Entity;

use App\Repository\TypeBusinessRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Type de business (contract manufacturing, full service…), choisi dans une liste par chaque produit.
 * Revue du sprint 3 : référentiel administrable (libellé et description) plutôt qu’une liste écrite dans le code.
 * Libellé unique sans tenir compte de la casse, des accents ni des espaces superflus.
 * ReferenceManager refuse la suppression d’un type de business utilisé par un produit.
 */
#[ORM\Entity(repositoryClass: TypeBusinessRepository::class)]
#[ORM\Table(name: 'type_business')]
#[ORM\UniqueConstraint(name: 'uniq_type_business_libelle', columns: ['libelle'])]
#[UniqueEntity(fields: ['libelle'], repositoryMethod: 'findSameLibelle', message: 'Ce type de business existe déjà.')]
class TypeBusiness
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_type_business')]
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
        // Espaces superflus retirés : « Full  Service » et « Full Service » désignent la même valeur.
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

    public function __toString(): string
    {
        return $this->libelle;
    }
}
