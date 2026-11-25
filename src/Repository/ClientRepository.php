<?php

namespace App\Repository;

use App\Entity\Client;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Recherche des clients et compteurs des données rattachées.
 * Le compteur de tarifs inclut les versions enregistrées, pas uniquement les tarifs actifs.
 */
class ClientRepository extends CatalogRepository
{
    public function businessCounts(Client $client): array
    {
        $counts = [];
        foreach (['produits' => [\App\Entity\Produit::class, 'e.client'], 'configurations' => [\App\Entity\ConfigurationProduction::class, 'p.client'], 'tarifs' => [\App\Entity\PriceList::class, 'p.client']] as $key => [$class, $path]) {
            // Tarifs : nombre de price lists (une par configuration tarifée), comme les lignes de la liste des tarifs,
            // et non le nombre de lignes de prix (éléments × versions).
            $qb = $this->getEntityManager()->createQueryBuilder()->select('tarifs' === $key ? 'COUNT(DISTINCT c.id)' : 'COUNT(e.id)')->from($class, 'e');
            if ('configurations' === $key) { $qb->join('e.produit', 'p'); }
            if ('tarifs' === $key) { $qb->join('e.configurationProduction', 'c')->join('c.produit', 'p'); }
            $counts[$key] = $qb->where($path.' = :client')->setParameter('client', $client)->getQuery()->getSingleScalarResult();
        }
        return $counts;
    }
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }
}
