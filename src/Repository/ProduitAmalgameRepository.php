<?php

namespace App\Repository;

use App\Entity\{Produit, ProduitAmalgame};
use Doctrine\Persistence\ManagerRegistry;

/**
 * Lit les amalgames d’un produit et les produits proposables (même client, hors lui-même).
 * Chaque relation étant stockée dans les deux sens, la lecture se fait depuis la colonne produit.
 */
class ProduitAmalgameRepository extends CatalogRepository
{
    public function pair(Produit $a, Produit $b): ?ProduitAmalgame
    {
        return $this->findOneBy(['produit' => $a, 'produitAmalgame' => $b]);
    }

    /** @return list<Produit> Produits amalgamés avec $product, triés par référence */
    public function amalgamatedWith(Produit $product): array
    {
        return $this->getEntityManager()->createQuery('SELECT p FROM App\\Entity\\Produit p WHERE p.id IN (SELECT IDENTITY(a.produitAmalgame) FROM App\\Entity\\ProduitAmalgame a WHERE a.produit = :p) ORDER BY p.reference')
            ->setParameter('p', $product)->getResult();
    }

    /** @return list<Produit> Autres produits du même client, triés par référence */
    public function candidates(Produit $product): array
    {
        if (null === $product->getClient()) {
            return [];
        }
        return $this->getEntityManager()->createQuery('SELECT p FROM App\\Entity\\Produit p WHERE p.client = :client AND p != :p ORDER BY p.reference')
            ->setParameter('client', $product->getClient())->setParameter('p', $product)->getResult();
    }

    public function countFor(Produit $product): int
    {
        return $this->count(['produit' => $product]);
    }

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProduitAmalgame::class);
    }
}
