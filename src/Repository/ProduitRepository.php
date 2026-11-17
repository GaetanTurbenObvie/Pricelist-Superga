<?php

namespace App\Repository;

use App\Entity\Produit;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Rattache l’entité Produit aux opérations Doctrine et à la recherche paginée de CatalogRepository.
 * La liste des produits est un tableau simple : recherche sur la référence, la désignation
 * et le nom du client, filtres client / type produit / type business.
 */
class ProduitRepository extends CatalogRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Produit::class);
    }
}
