<?php

namespace App\Entity;

use App\Repository\ProduitAmalgameRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Amalgame orienté : « produit » peut être enchaîné avec « produitAmalgame » sans nettoyage.
 * ProductAmalgameManager enregistre toujours les deux sens (A → B et B → A) ;
 * la base interdit l’auto-amalgame (chk_amalgame_distinct) et les doublons (uniq_amalgame).
 */
#[ORM\Entity(repositoryClass: ProduitAmalgameRepository::class)]
#[ORM\Table(name: 'produit_amalgame')]
#[ORM\UniqueConstraint(name: 'uniq_amalgame', columns: ['produit', 'produit_amalgame'])]
class ProduitAmalgame
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_amalgame')]
    private ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\ManyToOne(targetEntity: Produit::class, inversedBy: 'amalgames')]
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

    #[ORM\ManyToOne(targetEntity: Produit::class)]
    #[ORM\JoinColumn(name: 'produit_amalgame', referencedColumnName: 'id_produit', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Produit $produitAmalgame = null;

    public function getProduitAmalgame(): ?Produit
    {
        return $this->produitAmalgame;
    }
    public function setProduitAmalgame(?Produit $value): self
    {
        $this->produitAmalgame = $value;
        return $this;
    }

    #[Assert\Callback]
    public function validatePair(ExecutionContextInterface $context): void
    {
        if (null === $this->produit || null === $this->produitAmalgame) {
            return;
        }
        if ($this->produit === $this->produitAmalgame || (null !== $this->produit->getId() && $this->produit->getId() === $this->produitAmalgame->getId())) {
            $context->buildViolation('Un produit ne peut pas être amalgamé avec lui-même.')->atPath('produitAmalgame')->addViolation();
        }
        if ($this->produit->getClient() !== $this->produitAmalgame->getClient()) {
            $context->buildViolation('Un produit ne peut être amalgamé qu’avec un produit du même client.')->atPath('produitAmalgame')->addViolation();
        }
    }

    public function __toString(): string
    {
        return (string) $this->produit.' ↔ '.$this->produitAmalgame;
    }
}
