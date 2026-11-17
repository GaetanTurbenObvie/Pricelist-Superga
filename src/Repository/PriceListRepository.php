<?php

namespace App\Repository;

use App\Entity\PriceList;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Requêtes de versions tarifaires regroupées par leurs deux dimensions métier :
 * configuration et type de vente.
 * Une ligne représentative sert à identifier une combinaison, sans être forcément son tarif actif.
 */
class PriceListRepository extends CatalogRepository
{
    public function combination(PriceList $price): \Doctrine\ORM\QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.configurationProduction = :configurationProduction')->setParameter('configurationProduction', $price->getConfigurationProduction())
            ->andWhere('p.typeVenteProduit = :typeVenteProduit')->setParameter('typeVenteProduit', $price->getTypeVenteProduit());
    }

    public function applicable(PriceList $combination, \DateTimeInterface $date): ?PriceList
    {
        return $this->combination($combination)->andWhere('p.dateDebutValidite <= :date')
            ->setParameter('date', $date->format('Y-m-d'))->orderBy('p.dateDebutValidite', \SortDirection::Descending)
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    public function next(PriceList $combination, \DateTimeInterface $date): ?PriceList
    {
        return $this->combination($combination)->andWhere('p.dateDebutValidite > :date')
            ->setParameter('date', $date->format('Y-m-d'))->orderBy('p.dateDebutValidite', \SortDirection::Ascending)
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    public function history(PriceList $combination): array
    {
        return $this->combination($combination)->orderBy('p.dateDebutValidite', \SortDirection::Descending)->getQuery()->getResult();
    }

    public function combinations(string $query = '', string $status = '', ?\DateTimeInterface $date = null): array
    {
        // Conserver aussi les combinaisons dont aucune version n’a encore pris effet.
        return $this->combinationQuery($query, $status, $date)->getQuery()->getResult();
    }

    public function combinationQuery(string $query = '', string $status = '', ?\DateTimeInterface $date = null): \Doctrine\ORM\QueryBuilder
    {
        // MIN(id) choisit un représentant stable par combinaison, pas la version actuellement applicable.
        $qb = $this->createQueryBuilder('p')->where('p.id IN (SELECT MIN(v.id) FROM App\\Entity\\PriceList v GROUP BY v.configurationProduction, v.typeVenteProduit)')->orderBy('p.id', \SortDirection::Descending);
        if ('' !== trim($query)) {
            $qb->join('p.configurationProduction', 'c')->join('c.produit', 'product')
                ->andWhere('LOWER(product.reference) LIKE :q OR LOWER(product.designation) LIKE :q')->setParameter('q', '%'.mb_strtolower(trim($query)).'%');
        }
        // Le filtre porte sur l’existence d’une version : une combinaison peut être active et avoir un prix futur.
        if (in_array($status, ['active', 'future'], true)) {
            $operator = 'active' === $status ? '<=' : '>';
            $qb->andWhere('EXISTS (SELECT v2.id FROM App\\Entity\\PriceList v2 WHERE v2.configurationProduction = p.configurationProduction AND v2.typeVenteProduit = p.typeVenteProduit AND v2.dateDebutValidite '.$operator.' :date)')
                ->setParameter('date', ($date ?? new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris')))->format('Y-m-d'));
        }
        return $qb;
    }

    public function searchCombinations(string $query, string $status, int $page, \DateTimeInterface $date): array
    {
        $qb = $this->combinationQuery($query, $status, $date);
        $total = count(new \Doctrine\ORM\Tools\Pagination\Paginator($qb));
        $pages = max(1, (int) ceil($total / 15));
        $page = min(max(1, $page), $pages);
        $qb->setFirstResult(($page - 1) * 15)->setMaxResults(15);
        return ['items' => $qb->getQuery()->getResult(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PriceList::class);
    }
}
