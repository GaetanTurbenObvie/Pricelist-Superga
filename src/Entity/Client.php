<?php

namespace App\Entity;

use App\Enum\{ProductType, BusinessType};
use App\Repository\ClientRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Client auquel sont rattachés les produits.
 * Les clés étrangères empêchent sa suppression tant que des produits le référencent.
 */
#[ORM\Entity(repositoryClass: ClientRepository::class)]
#[ORM\Table(name: 'client')]
class Client
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_client')]
    private ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\Column(name: 'nom_client', type: 'string', length: 255, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $nomClient = '';

    public function getNomClient(): string
    {
        return $this->nomClient;
    }
    public function setNomClient(string $value): self
    {
        $this->nomClient = $value;
        return $this;
    }

    #[ORM\Column(name: 'adresse_siege_client', type: 'text', nullable: false)]
    #[Assert\NotBlank]
    private string $adresseSiegeClient = '';

    public function getAdresseSiegeClient(): string
    {
        return $this->adresseSiegeClient;
    }
    public function setAdresseSiegeClient(string $value): self
    {
        $this->adresseSiegeClient = $value;
        return $this;
    }

    public function __toString(): string
    {
        return $this->nomClient;
    }
}

