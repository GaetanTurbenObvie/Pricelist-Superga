<?php

namespace App\Service;

use App\Entity\ConfigurationProduction;
use App\Entity\Produit;
use Doctrine\DBAL\Connection;

/**
 * Supprime un produit ou une configuration et leurs dépendances dans une transaction.
 * Les DELETE DBAL suivent l’ordre des clés étrangères RESTRICT ; ils ne déclenchent pas
 * les événements ORM et ne synchronisent pas les entités déjà chargées en mémoire.
 */
class ProductDeletionManager
{
    public function __construct(private Connection $connection) {}

    public function deleteProduct(Produit $product): void
    {
        $id = $product->getId() ?? throw new \DomainException('Le produit doit exister pour être supprimé.');
        // Supprimer les enfants avant leur parent ; une erreur annule toute la suppression.
        $this->connection->transactional(function (Connection $connection) use ($id): void {
            $connection->executeStatement('DELETE FROM price_list WHERE configuration_production IN (SELECT id_configuration FROM configuration_production WHERE produit = :id)', ['id' => $id]);
            $connection->executeStatement('DELETE FROM configuration_production WHERE produit = :id', ['id' => $id]);
            // Les amalgames sont stockés dans les deux sens : retirer les lignes où le produit est source ou cible.
            $partners = $connection->fetchFirstColumn('SELECT produit_amalgame FROM produit_amalgame WHERE produit = :id', ['id' => $id]);
            $connection->executeStatement('DELETE FROM produit_amalgame WHERE produit = :id OR produit_amalgame = :id', ['id' => $id]);
            // Cardinalité 1,N : un partenaire resté sans amalgame repasse à « Amalgamable : Non ».
            if ($partners) {
                $connection->executeStatement('UPDATE produit SET amalgamable = false WHERE id_produit IN (:partners) AND NOT EXISTS (SELECT 1 FROM produit_amalgame a WHERE a.produit = produit.id_produit)', ['partners' => $partners], ['partners' => \Doctrine\DBAL\ArrayParameterType::INTEGER]);
            }
            $connection->executeStatement('DELETE FROM produit WHERE id_produit = :id', ['id' => $id]);
        });
    }

    public function deleteConfiguration(ConfigurationProduction $configuration): void
    {
        $id = $configuration->getId() ?? throw new \DomainException('La configuration doit exister pour être supprimée.');
        $this->connection->transactional(function (Connection $connection) use ($id): void {
            $connection->executeStatement('DELETE FROM price_list WHERE configuration_production = :id', ['id' => $id]);
            $connection->executeStatement('DELETE FROM configuration_production WHERE id_configuration = :id', ['id' => $id]);
        });
    }
}
