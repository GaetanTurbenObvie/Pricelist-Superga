<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Date de saisie de chaque tarif : l’historique indique « remplacé par le tarif du 24/11, saisi le 25/11 »
 * et un tarif antidaté « saisi le …, avec effet au … ». Vide pour les tarifs saisis avant cette migration.
 */
final class Version20261125140000 extends AbstractMigration
{
    public function getDescription(): string { return 'Web Price List : date de saisie des tarifs'; }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform, 'PostgreSQL requis.');
        $this->addSql('ALTER TABLE price_list ADD saisi_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform, 'PostgreSQL requis.');
        $this->addSql('ALTER TABLE price_list DROP saisi_le');
    }
}
