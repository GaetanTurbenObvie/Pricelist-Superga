<?php

namespace App\Repository;

use App\Entity\PallierProduction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Rattache l’entité PallierProduction aux opérations Doctrine et à la recherche paginée de CatalogRepository.
 */
class PallierProductionRepository extends CatalogRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PallierProduction::class);
    }

    /**
     * Palliers identiques pour UniqueEntity : site comparé sans casse ni espaces superflus,
     * autres caractéristiques à l’identique (le volume est comparé numériquement par PostgreSQL).
     *
     * @param array{siteProduction: string, quantiteConditionnee: ?int, uniteConditionnement: string, volumeFabrique: ?string, uniteFabrication: string} $criteria
     *
     * @return list<PallierProduction>
     */
    public function findIdentical(array $criteria): array
    {
        return $this->createQueryBuilder('p')
            ->where('LOWER(TRIM(p.siteProduction)) = :site')->setParameter('site', mb_strtolower(trim((string) $criteria['siteProduction'])))
            ->andWhere('p.quantiteConditionnee = :quantite')->setParameter('quantite', $criteria['quantiteConditionnee'])
            ->andWhere('p.uniteConditionnement = :uniteConditionnement')->setParameter('uniteConditionnement', $criteria['uniteConditionnement'])
            ->andWhere('p.volumeFabrique = :volume')->setParameter('volume', $criteria['volumeFabrique'])
            ->andWhere('p.uniteFabrication = :uniteFabrication')->setParameter('uniteFabrication', $criteria['uniteFabrication'])
            ->getQuery()->getResult();
    }
}

