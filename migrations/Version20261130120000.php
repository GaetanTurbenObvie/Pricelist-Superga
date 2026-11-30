<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Orthographe : « pallier » devient « palier » dans le schéma (table, colonnes, séquence), données conservées.
 */
final class Version20261130120000 extends AbstractMigration
{
    public function getDescription(): string { return 'Web Price List : pallier_production renommé palier_production'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pallier_production RENAME TO palier_production');
        $this->addSql('ALTER TABLE palier_production RENAME COLUMN id_pallier TO id_palier');
        $this->addSql('ALTER SEQUENCE IF EXISTS pallier_production_id_pallier_seq RENAME TO palier_production_id_palier_seq');
        $this->addSql('ALTER TABLE configuration_production RENAME COLUMN pallier_production TO palier_production');
        // Index et clés étrangères : noms recalculés par Doctrine à partir des nouveaux noms.
        $this->addSql('ALTER INDEX idx_2fde3db0e19f833b RENAME TO IDX_2FDE3DB01FBE39E4');
        $this->addSql('ALTER INDEX idx_e19f833bf3e43e25 RENAME TO IDX_1FBE39E4F3E43E25');
        $this->addSql('ALTER TABLE configuration_production RENAME CONSTRAINT fk_2fde3db0e19f833b TO FK_2FDE3DB01FBE39E4');
        $this->addSql('ALTER TABLE palier_production RENAME CONSTRAINT fk_e19f833bf3e43e25 TO FK_1FBE39E4F3E43E25');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE palier_production RENAME CONSTRAINT FK_1FBE39E4F3E43E25 TO fk_e19f833bf3e43e25');
        $this->addSql('ALTER TABLE configuration_production RENAME CONSTRAINT FK_2FDE3DB01FBE39E4 TO fk_2fde3db0e19f833b');
        $this->addSql('ALTER INDEX IDX_1FBE39E4F3E43E25 RENAME TO idx_e19f833bf3e43e25');
        $this->addSql('ALTER INDEX IDX_2FDE3DB01FBE39E4 RENAME TO idx_2fde3db0e19f833b');
        $this->addSql('ALTER TABLE configuration_production RENAME COLUMN palier_production TO pallier_production');
        $this->addSql('ALTER SEQUENCE IF EXISTS palier_production_id_palier_seq RENAME TO pallier_production_id_pallier_seq');
        $this->addSql('ALTER TABLE palier_production RENAME COLUMN id_palier TO id_pallier');
        $this->addSql('ALTER TABLE palier_production RENAME TO pallier_production');
    }
}
