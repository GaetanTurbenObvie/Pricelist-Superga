<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pas de configuration en double : un produit peut avoir plusieurs configurations (autre type d’OF, autre pallier),
 * mais jamais deux fois le même produit avec le même type d’OF et le même pallier.
 * Arrêt si des doublons existent déjà : ils doivent être fusionnés avant, rien n’est supprimé automatiquement.
 */
final class Version20261125000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Web Price List : configuration unique par produit, type d’OF et pallier'; }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform, 'PostgreSQL requis.');
        $duplicates = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM (SELECT 1 FROM configuration_production GROUP BY produit, type_of, pallier_production HAVING COUNT(*) > 1) d');
        $this->abortIf($duplicates > 0, sprintf('%d configuration(s) en double (même produit, type d’OF et pallier) : fusionnez-les avant cette migration.', $duplicates));
        $this->addSql('CREATE UNIQUE INDEX uniq_configuration ON configuration_production (produit, type_of, pallier_production)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform, 'PostgreSQL requis.');
        $this->addSql('DROP INDEX uniq_configuration');
    }
}
