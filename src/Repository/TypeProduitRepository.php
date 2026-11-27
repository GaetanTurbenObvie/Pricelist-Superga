<?php

namespace App\Repository;

use App\Entity\TypeProduit;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Rattache l’entité TypeProduit aux opérations Doctrine et à la recherche paginée de CatalogRepository.
 */
class TypeProduitRepository extends CatalogRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TypeProduit::class);
    }

    /**
     * TypeProduits de même libellé pour UniqueEntity, sans tenir compte de la casse ni des accents.
     *
     * @param array{libelle: string} $criteria
     *
     * @return list<TypeProduit>
     */
    public function findSameLibelle(array $criteria): array
    {
        return $this->createQueryBuilder('s')
            ->where('SANS_ACCENT(s.libelle) = :libelle')
            ->setParameter('libelle', \App\Doctrine\SansAccent::fold((string) $criteria['libelle']))
            ->getQuery()->getResult();
    }
}
