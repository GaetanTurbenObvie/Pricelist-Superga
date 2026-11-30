<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Conditionnement (type de vente figé) reçoit une description, comme Fabrication (« Coût au palier de production »).
 * Une description déjà saisie n'est pas écrasée.
 */
final class Version20261130100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Description du type de vente figé Conditionnement';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE type_vente_produit SET description = 'Coût de conditionnement à l''unité' WHERE fige = true AND libelle = 'Conditionnement' AND (description IS NULL OR TRIM(description) = '')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE type_vente_produit SET description = NULL WHERE fige = true AND libelle = 'Conditionnement' AND description = 'Coût de conditionnement à l''unité'");
    }
}
