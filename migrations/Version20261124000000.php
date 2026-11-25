<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Valeurs obligatoires pour lesquelles 0 n’a pas de sens : quantité conditionnée et volume fabriqué d’un pallier,
 * montant d’un élément du prix. Le pourcentage de pertes et la tolérance gardent 0 (aucune perte, aucune tolérance).
 * Arrêt si une donnée existante vaut 0 : elle doit être corrigée avant, rien n’est modifié automatiquement.
 */
final class Version20261124000000 extends AbstractMigration
{
    private const CHECKS = [
        ['pallier_production', 'chk_quantite_conditionnee', 'quantite_conditionnee'],
        ['pallier_production', 'chk_volume_fabrique', 'volume_fabrique'],
        ['price_list', 'chk_tarif_unitaire', 'tarif_unitaire'],
    ];

    public function getDescription(): string { return 'Web Price List : quantité, volume et montant strictement positifs'; }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform, 'PostgreSQL requis.');
        foreach (self::CHECKS as [$table, $constraint, $column]) {
            $rows = (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s <= 0', $table, $column));
            $this->abortIf($rows > 0, sprintf('%d ligne(s) de %s ont %s à 0 : corrigez-les avant cette migration.', $rows, $table, $column));
            $this->addSql(sprintf('ALTER TABLE %s DROP CONSTRAINT %s', $table, $constraint));
            $this->addSql(sprintf('ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s > 0)', $table, $constraint, $column));
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform, 'PostgreSQL requis.');
        foreach (self::CHECKS as [$table, $constraint, $column]) {
            $this->addSql(sprintf('ALTER TABLE %s DROP CONSTRAINT %s', $table, $constraint));
            $this->addSql(sprintf('ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s >= 0)', $table, $constraint, $column));
        }
    }
}
