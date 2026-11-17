<?php

namespace App\Repository;

use App\Entity\ConfigurationProduction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Rattache l’entité ConfigurationProduction aux opérations Doctrine et à la recherche paginée de CatalogRepository.
 */
class ConfigurationProductionRepository extends CatalogRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ConfigurationProduction::class);
    }
}

