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
     * Palliers identiques pour UniqueEntity : même site du référentiel et mêmes caractéristiques
     * et même % de pertes (volume et pertes comparés numériquement par PostgreSQL).
     *
     * @param array{siteProduction: ?\App\Entity\Site, quantiteConditionnee: ?int, uniteConditionnement: string, volumeFabrique: ?string, uniteFabrication: string, pourcentageDePertes: ?string} $criteria
     *
     * @return list<PallierProduction>
     */
    public function findIdentical(array $criteria): array
    {
        if (null === $criteria['siteProduction']) {
            return []; // Site manquant : signalé par NotNull, pas comme doublon.
        }
        return $this->createQueryBuilder('p')
            ->where('p.siteProduction = :site')->setParameter('site', $criteria['siteProduction'])
            ->andWhere('p.quantiteConditionnee = :quantite')->setParameter('quantite', $criteria['quantiteConditionnee'])
            ->andWhere('p.uniteConditionnement = :uniteConditionnement')->setParameter('uniteConditionnement', $criteria['uniteConditionnement'])
            ->andWhere('p.volumeFabrique = :volume')->setParameter('volume', $criteria['volumeFabrique'])
            ->andWhere('p.uniteFabrication = :uniteFabrication')->setParameter('uniteFabrication', $criteria['uniteFabrication'])
            ->andWhere('p.pourcentageDePertes = :pertes')->setParameter('pertes', $criteria['pourcentageDePertes'])
            ->getQuery()->getResult();
    }
}

