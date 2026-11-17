<?php

namespace App\Repository;

use App\Entity\TypeOf;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Rattache l’entité TypeOf aux opérations Doctrine et à la recherche paginée de CatalogRepository.
 */
class TypeOfRepository extends CatalogRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TypeOf::class);
    }
}

