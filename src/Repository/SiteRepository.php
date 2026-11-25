<?php

namespace App\Repository;

use App\Entity\Site;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Rattache l’entité Site aux opérations Doctrine et à la recherche paginée de CatalogRepository.
 */
class SiteRepository extends CatalogRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Site::class);
    }

    /**
     * Sites de même libellé pour UniqueEntity, sans tenir compte de la casse ni des accents.
     *
     * @param array{libelle: string} $criteria
     *
     * @return list<Site>
     */
    public function findSameLibelle(array $criteria): array
    {
        return $this->createQueryBuilder('s')
            ->where('SANS_ACCENT(s.libelle) = :libelle')
            ->setParameter('libelle', \App\Doctrine\SansAccent::fold((string) $criteria['libelle']))
            ->getQuery()->getResult();
    }
}
