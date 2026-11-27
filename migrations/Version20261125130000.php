<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Revue du sprint 3 (25/11) : corriger le tarif en vigueur (montants, date de début) avec effet rétroactif, sans perdre l’historique.
 * La saisie corrigée est marquée « corrigée le » (corrige_le) et ne s’applique plus ; la correction est une nouvelle saisie
 * avec un numéro de correction (unique, même à une date déjà utilisée). Les prix existants sont des saisies ordinaires (0).
 */
final class Version20261125130000 extends AbstractMigration
{
    public function getDescription(): string { return 'Web Price List : correction d’un tarif déjà commencé (numéro et date de correction)'; }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform, 'PostgreSQL requis.');
        $this->addSql('ALTER TABLE price_list ADD correction SMALLINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE price_list ADD corrige_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('DROP INDEX uniq_price_combination');
        $this->addSql('CREATE UNIQUE INDEX uniq_price_combination ON price_list (configuration_production, type_vente_produit, date_debut_validite, correction)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform, 'PostgreSQL requis.');
        $corrections = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM price_list WHERE correction > 0');
        $this->abortIf($corrections > 0, sprintf('%d prix corrigé(s) : sans numéro de correction, ils entreraient en conflit avec la saisie d’origine.', $corrections));
        $this->addSql('DROP INDEX uniq_price_combination');
        $this->addSql('CREATE UNIQUE INDEX uniq_price_combination ON price_list (configuration_production, type_vente_produit, date_debut_validite)');
        $this->addSql('ALTER TABLE price_list DROP corrige_le');
        $this->addSql('ALTER TABLE price_list DROP correction');
    }
}
