<?php

namespace App\Entity;

use App\Repository\SiteRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Site de production, choisi dans une liste par chaque pallier.
 * Référentiel pour qu’un même site ne soit jamais écrit de plusieurs façons (« Site A », « site  a »…) :
 * libellé unique sans tenir compte de la casse ni des espaces superflus.
 * ReferenceManager refuse la suppression d’un site utilisé par un pallier.
 */
#[ORM\Entity(repositoryClass: SiteRepository::class)]
#[ORM\Table(name: 'site')]
#[ORM\UniqueConstraint(name: 'uniq_site_libelle', columns: ['libelle'])]
#[UniqueEntity(fields: ['libelle'], repositoryMethod: 'findSameLibelle', message: 'Ce site existe déjà.')]
class Site
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_site')]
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
        // Espaces superflus retirés : « Site  A » et « Site A » désignent le même site.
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
