<?php

namespace App\Service;

use App\Entity\{Produit, ProduitAmalgame};
use App\Repository\ProduitAmalgameRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Règles d’amalgame : produits existants du même client, jamais avec eux-mêmes,
 * relation réciproque (A → B et B → A) et cardinalité 1,N pour un produit amalgamable.
 * Le statut « amalgamable » des partenaires est tenu à jour à chaque ajout ou retrait.
 */
class ProductAmalgameManager
{
    public function __construct(private EntityManagerInterface $em, private ProduitAmalgameRepository $relations) {}

    /**
     * Remplace la liste des amalgames de $product par $selected (écran à cases à cocher).
     *
     * @param iterable<Produit> $selected
     *
     * @throws \DomainException Si la sélection enfreint une règle métier
     */
    public function replace(Produit $product, iterable $selected): void
    {
        $this->assertPersisted($product);
        $wanted = [];
        foreach ($selected as $other) {
            $this->assertAllowed($product, $other);
            $wanted[$other->getId()] = $other;
        }
        if (!$product->isAmalgamable() && $wanted) {
            throw new \DomainException('Passez d’abord le produit en « Amalgamable : Oui » dans ses informations.');
        }
        if ($product->isAmalgamable() && !$wanted) {
            throw new \DomainException('Un produit amalgamable doit être amalgamé avec au moins un produit. Cochez un produit ou passez « Amalgamable » à Non.');
        }

        $this->em->wrapInTransaction(function () use ($product, $wanted): void {
            $current = [];
            foreach ($this->relations->amalgamatedWith($product) as $other) { $current[$other->getId()] = $other; }
            foreach (array_diff_key($current, $wanted) as $other) { $this->unlink($product, $other); }
            foreach (array_diff_key($wanted, $current) as $other) { $this->link($product, $other); }
            $this->em->flush();
            $this->syncPartners(array_diff_key($current, $wanted));
        });
    }

    /** @throws \DomainException Si l’amalgame est interdit ou existe déjà */
    public function add(Produit $a, Produit $b): void
    {
        $this->assertAllowed($a, $b);
        if ($this->relations->pair($a, $b)) {
            throw new \DomainException('Ces produits sont déjà amalgamés.');
        }
        $this->em->wrapInTransaction(function () use ($a, $b): void {
            $this->link($a, $b);
            $this->em->flush();
        });
    }

    /** Retire A ↔ B dans les deux sens ; un produit sans amalgame restant repasse à « Non ». */
    public function remove(Produit $a, Produit $b): void
    {
        $this->em->wrapInTransaction(function () use ($a, $b): void {
            $this->unlink($a, $b);
            $this->em->flush();
            $this->syncPartners([$a, $b]);
        });
    }

    /** Retire tous les amalgames d’un produit passé à « Amalgamable : Non ». */
    public function clear(Produit $product): void
    {
        $partners = $this->relations->amalgamatedWith($product);
        if (!$partners) {
            return;
        }
        $this->em->wrapInTransaction(function () use ($product, $partners): void {
            foreach ($partners as $other) { $this->unlink($product, $other); }
            $this->em->flush();
            $this->syncPartners($partners);
        });
    }

    public function hasAmalgames(Produit $product): bool
    {
        return null !== $product->getId() && $this->relations->countFor($product) > 0;
    }

    /** @throws \DomainException */
    private function assertAllowed(Produit $a, Produit $b): void
    {
        if ($a === $b || (null !== $a->getId() && $a->getId() === $b->getId())) {
            throw new \DomainException('Un produit ne peut pas être amalgamé avec lui-même.');
        }
        $this->assertPersisted($a);
        $this->assertPersisted($b);
        if (null === $a->getClient() || $a->getClient() !== $b->getClient()) {
            throw new \DomainException('Un produit ne peut être amalgamé qu’avec un produit du même client.');
        }
    }

    /** @throws \DomainException */
    private function assertPersisted(Produit $product): void
    {
        if (null === $product->getId() || !$this->em->contains($product)) {
            throw new \DomainException('Les produits doivent exister avant d’être amalgamés.');
        }
    }

    private function link(Produit $a, Produit $b): void
    {
        // Enregistrer les deux sens : cocher B sur la fiche de A rend aussi A visible sur la fiche de B.
        foreach ([[$a, $b], [$b, $a]] as [$source, $target]) {
            if (!$this->relations->pair($source, $target)) {
                $relation = (new ProduitAmalgame())->setProduit($source)->setProduitAmalgame($target);
                $source->getAmalgames()->add($relation);
                $this->em->persist($relation);
            }
            $source->setAmalgamable(true);
        }
    }

    private function unlink(Produit $a, Produit $b): void
    {
        foreach ([[$a, $b], [$b, $a]] as [$source, $target]) {
            if ($relation = $this->relations->pair($source, $target)) {
                $source->getAmalgames()->removeElement($relation);
                $this->em->remove($relation);
            }
        }
    }

    /** @param iterable<Produit> $products */
    private function syncPartners(iterable $products): void
    {
        // Maintenir la cardinalité 1,N : un produit « Oui » sans amalgame restant repasse à « Non ».
        $changed = false;
        foreach ($products as $product) {
            if ($product->isAmalgamable() && 0 === $this->relations->countFor($product)) {
                $product->setAmalgamable(false);
                $changed = true;
            }
        }
        if ($changed) {
            $this->em->flush();
        }
    }
}
