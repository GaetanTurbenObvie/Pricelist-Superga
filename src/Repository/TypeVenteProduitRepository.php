<?php

namespace App\Repository;

use App\Entity\TypeVenteProduit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Rattache l’entité TypeVenteProduit aux opérations Doctrine et à la recherche paginée de CatalogRepository.
 */
class TypeVenteProduitRepository extends CatalogRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TypeVenteProduit::class);
    }
}

