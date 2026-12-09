<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130125220 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Réglages des plugins (déclarés dans plugin.json, secrets chiffrés).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE plugin_setting (id UUID NOT NULL, value TEXT NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, plugin_id VARCHAR(64) NOT NULL, code VARCHAR(40) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX plugin_setting_key ON plugin_setting (plugin_id, code)');
        $this->addSql('ALTER TABLE installed_plugin ADD settings JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE plugin_setting');
        $this->addSql('ALTER TABLE installed_plugin DROP settings');
    }
}
