<?php

namespace App\Repository;

use App\Entity\TypeVenteProduit;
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

    /**
     * Types de vente de même libellé pour UniqueEntity, sans tenir compte de la casse ni des accents.
     *
     * @param array{libelle: string} $criteria
     *
     * @return list<TypeVenteProduit>
     */
    public function findSameLibelle(array $criteria): array
    {
        return $this->createQueryBuilder('t')
            ->where('SANS_ACCENT(t.libelle) = :libelle')
            ->setParameter('libelle', \App\Doctrine\SansAccent::fold((string) $criteria['libelle']))
            ->getQuery()->getResult();
    }
}
