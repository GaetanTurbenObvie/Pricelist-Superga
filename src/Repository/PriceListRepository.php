<?php

namespace App\Repository;

use App\Entity\PriceList;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Prix des price lists : une ligne par élément du prix (configuration + type de vente + date de début).
 * Les lignes d’une configuration qui partagent une date forment un tarif (version complète) ; voir PriceSheets.
 */
class PriceListRepository extends CatalogRepository
{
    public function hasPrices(\App\Entity\ConfigurationProduction $configuration): bool
    {
        return $this->count(['configurationProduction' => $configuration]) > 0;
    }

    /** Configurations qui n’ont pas encore de price list : seules proposées pour en créer une (une price list par configuration). */
    public function unpricedConfigurations(\Doctrine\ORM\EntityRepository $configurations): \Doctrine\ORM\QueryBuilder
    {
        // Regroupées par client (ordre alphabétique), puis par référence produit, type d’OF et pallier.
        return $configurations->createQueryBuilder('c')->join('c.produit', 'p')->addSelect('p')->join('p.client', 'cl')->addSelect('cl')
            ->join('c.typeOf', 't')->addSelect('t')->join('c.pallierProduction', 'pp')->addSelect('pp')->join('pp.siteProduction', 's')->addSelect('s')
            ->where('NOT EXISTS (SELECT v.id FROM App\Entity\PriceList v WHERE v.configurationProduction = c)')
            ->orderBy('cl.nomClient', \SortDirection::Ascending)->addOrderBy('p.reference', \SortDirection::Ascending)->addOrderBy('t.libelle', \SortDirection::Ascending)
            ->addOrderBy('s.libelle', \SortDirection::Ascending)->addOrderBy('pp.quantiteConditionnee', \SortDirection::Ascending)->addOrderBy('c.id', \SortDirection::Ascending);
    }

    /** Supprime une version à venir avant de la remplacer par une nouvelle saisie à la même date. */
    public function deleteVersion(\App\Entity\ConfigurationProduction $configuration, \DateTimeInterface $date): void
    {
        $this->createQueryBuilder('p')->delete()
            ->where('p.configurationProduction = :configuration')->setParameter('configuration', $configuration)
            ->andWhere('p.dateDebutValidite = :date')->setParameter('date', $date->format('Y-m-d'))
            ->andWhere('p.corrigeLe IS NULL')
            ->getQuery()->execute();
    }

    /** Correction du tarif en vigueur : sa saisie n’est pas supprimée, elle est marquée « corrigée » et reste dans l’historique. */
    public function markCorrected(\App\Entity\ConfigurationProduction $configuration, \DateTimeInterface $date, \DateTimeImmutable $on): void
    {
        $this->createQueryBuilder('p')->update()->set('p.corrigeLe', ':on')->setParameter('on', $on, 'datetime_immutable')
            ->where('p.configurationProduction = :configuration')->setParameter('configuration', $configuration)
            ->andWhere('p.dateDebutValidite = :date')->setParameter('date', $date->format('Y-m-d'))
            ->andWhere('p.corrigeLe IS NULL')
            ->getQuery()->execute();
    }

    /** Numéro de la prochaine saisie de correction d’une configuration. */
    public function nextCorrection(\App\Entity\ConfigurationProduction $configuration): int
    {
        return 1 + (int) $this->createQueryBuilder('p')->select('MAX(p.correction)')
            ->where('p.configurationProduction = :configuration')->setParameter('configuration', $configuration)
            ->getQuery()->getSingleScalarResult();
    }

    /** Tableau de bord : nombre de configurations dont la price list a un tarif en vigueur. */
    public function countInForce(\DateTimeInterface $date): int
    {
        return (int) $this->createQueryBuilder('p')->select('COUNT(DISTINCT IDENTITY(p.configurationProduction))')
            ->where('p.dateDebutValidite <= :date')->setParameter('date', $date->format('Y-m-d'))
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * Toutes les versions des configurations données, avec leur type de vente, en une requête.
     *
     * @param list<\App\Entity\ConfigurationProduction> $configurations
     *
     * @return list<PriceList>
     */
    public function versionsOf(array $configurations): array
    {
        if (!$configurations) {
            return [];
        }
        return $this->createQueryBuilder('p')->join('p.typeVenteProduit', 't')->addSelect('t')
            ->where('p.configurationProduction IN (:configurations)')->setParameter('configurations', $configurations)
            ->orderBy('p.dateDebutValidite', \SortDirection::Ascending)->addOrderBy('p.id', \SortDirection::Ascending)
            ->getQuery()->getResult();
    }

    /**
     * Liste des tarifs : une ligne par configuration qui a au moins un tarif (sa price list).
     * Recherche sans accents sur la référence, la désignation et le client ; filtres statut et client.
     *
     * @return array{items: list<\App\Entity\ConfigurationProduction>, total: int, page: int, pages: int}
     */
    public function searchConfigurations(string $query, string $status, string $client, int $page, \DateTimeInterface $date, int $limit = 15): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder()->select('c', 'product', 'cl')
            ->from(\App\Entity\ConfigurationProduction::class, 'c')->join('c.produit', 'product')->join('product.client', 'cl')
            ->where('EXISTS (SELECT v.id FROM App\\Entity\\PriceList v WHERE v.configurationProduction = c)')
            ->orderBy('product.reference', \SortDirection::Ascending)->addOrderBy('c.id', \SortDirection::Ascending);
        if ('' !== trim($query)) {
            $qb->andWhere('SANS_ACCENT(product.reference) LIKE :q OR SANS_ACCENT(product.designation) LIKE :q OR SANS_ACCENT(cl.nomClient) LIKE :q')
                ->setParameter('q', '%'.\App\Doctrine\SansAccent::fold($query).'%');
        }
        if (ctype_digit($client)) {
            $qb->andWhere('cl.id = :client')->setParameter('client', (int) $client);
        }
        // Une configuration peut avoir à la fois un tarif actif et un tarif à venir.
        if (in_array($status, ['active', 'future'], true)) {
            $qb->andWhere('EXISTS (SELECT s.id FROM App\\Entity\\PriceList s WHERE s.configurationProduction = c AND s.corrigeLe IS NULL AND s.dateDebutValidite '.('active' === $status ? '<=' : '>').' :date)')
                ->setParameter('date', $date->format('Y-m-d'));
        }
        $total = count(new \Doctrine\ORM\Tools\Pagination\Paginator($qb));
        $pages = max(1, (int) ceil($total / $limit));
        $page = min(max(1, $page), $pages);
        $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit);
        return ['items' => iterator_to_array(new \Doctrine\ORM\Tools\Pagination\Paginator($qb)), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Clients qui ont au moins une configuration tarifée : choix du filtre « Client » de la liste des tarifs. */
    public function pricedClients(): array
    {
        return $this->getEntityManager()->createQuery('SELECT DISTINCT cl FROM App\\Entity\\Client cl JOIN App\\Entity\\Produit pr WITH pr.client = cl JOIN App\\Entity\\ConfigurationProduction c WITH c.produit = pr WHERE EXISTS (SELECT v.id FROM App\\Entity\\PriceList v WHERE v.configurationProduction = c) ORDER BY cl.nomClient ASC')->getResult();
    }

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PriceList::class);
    }
}
