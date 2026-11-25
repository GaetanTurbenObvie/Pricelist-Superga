<?php

namespace App\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Recherche et pagination communes aux catalogues Doctrine.
 * Les noms de champs proviennent des définitions internes du catalogue ; seules les valeurs
 * de recherche sont fournies par l’utilisateur et liées comme paramètres de requête.
 */
abstract class CatalogRepository extends ServiceEntityRepository
{
    /**
     * @param list<string> $searchFields Propriétés Doctrine ou chemins relation.propriété définis côté serveur
     * @param array<string, mixed> $filters Valeurs préalablement vérifiées par le contrôleur
     * @param list<string> $sort Propriétés ou chemins relation.propriété de tri croissant (texte sans tenir compte des accents ni de la casse, nombres par valeur) ; vide = plus récents d’abord
     *
     * @return array{items: array, total: int, page: int, pages: int}
     */
    public function search(string $query, array $searchFields, array $filters, int $page, int $limit = 15, array $sort = []): array
    {
        $qb = $this->createQueryBuilder('e');
        $joins = [];
        // Résoudre les chemins relation(.relation).propriété avec une seule jointure par relation, ex. produit.client.nomClient.
        // Renvoie l'expression DQL et le type Doctrine de la propriété (texte, entier, décimal…).
        $resolve = function (string $field) use ($qb, &$joins): array {
            $parts = explode('.', $field);
            $property = array_pop($parts);
            $alias = 'e';
            $metadata = $this->getClassMetadata();
            foreach ($parts as $relation) {
                $next = 'e' === $alias ? $relation : $alias.'_'.$relation;
                if (!isset($joins[$next])) { $qb->leftJoin($alias.'.'.$relation, $next); $joins[$next] = true; }
                $metadata = $this->getEntityManager()->getClassMetadata($metadata->getAssociationTargetClass($relation));
                $alias = $next;
            }
            return [$alias.'.'.$property, $metadata->hasField($property) ? $metadata->getTypeOfField($property) : null];
        };
        $types = [];
        foreach ($searchFields as $key => $field) {
            [$searchFields[$key], $types[$key]] = $resolve($field);
        }
        if ('' !== trim($query) && $searchFields) {
            $or = $qb->expr()->orX();
            $usesText = false;
            $numeric = str_replace(',', '.', trim($query));
            foreach ($searchFields as $key => $field) {
                $type = $types[$key];
                // Une égalité numérique évite LOWER/LIKE sur les colonnes NUMERIC ou INTEGER de PostgreSQL.
                if (in_array($type, ['integer', 'decimal'], true)) {
                    if (is_numeric($numeric) && ('decimal' === $type || ctype_digit($numeric))) {
                        $or->add($field.' = :numeric_'.$key);
                        $qb->setParameter('numeric_'.$key, $numeric);
                    }
                } else {
                    // Sans tenir compte des accents ni de la casse : « etiquetage » trouve « Étiquetage ».
                    $or->add($qb->expr()->like('SANS_ACCENT('.$field.')', ':search'));
                    $usesText = true;
                }
            }
            $qb->andWhere($or->count() ? $or : '1 = 0');
            if ($usesText) { $qb->setParameter('search', '%'.\App\Doctrine\SansAccent::fold($query).'%'); }
        }
        foreach ($filters as $field => $value) {
            if (null !== $value && '' !== $value) {
                // Chemin relation.champ : mêmes jointures que la recherche (ex. produit.client).
                $parameter = 'filter_'.str_replace('.', '_', $field);
                $qb->andWhere($resolve($field)[0].' = :'.$parameter)->setParameter($parameter, $value);
            }
        }
        foreach ($sort as $i => $field) {
            // Ordre alphanumérique : « éco » se range avec « eco », « b » avec « B » ; les nombres par valeur (5 000 avant 10 000).
            [$expression, $type] = $resolve($field);
            $qb->addSelect((in_array($type, ['integer', 'decimal'], true) ? $expression : 'SANS_ACCENT('.$expression.')').' AS HIDDEN sort_'.$i)->addOrderBy('sort_'.$i, \SortDirection::Ascending);
        }
        // Départage stable pour la pagination ; seul ordre quand aucun tri n'est défini.
        $qb->addOrderBy('e.id', $sort ? \SortDirection::Ascending : \SortDirection::Descending);
        $count = count(new Paginator($qb));
        $pages = max(1, (int) ceil($count / $limit));
        // Ramener une page hors limites dans la plage réelle, y compris après modification des filtres.
        $page = min(max(1, $page), $pages);
        $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit);
        return ['items' => iterator_to_array(new Paginator($qb)), 'total' => $count, 'page' => $page, 'pages' => $pages];
    }
}
