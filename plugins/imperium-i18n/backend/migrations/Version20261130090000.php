<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'imperium.i18n : réglages des langues, traductions de l’instance, contributions au market.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS plugin_imperium_i18n_settings (id UUID NOT NULL, default_locale VARCHAR(16) NOT NULL, currency VARCHAR(3) NOT NULL, locales JSON NOT NULL, revision INT NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE IF NOT EXISTS plugin_imperium_i18n_translation (id UUID NOT NULL, domain VARCHAR(64) NOT NULL, locale VARCHAR(16) NOT NULL, source TEXT NOT NULL, source_hash VARCHAR(64) NOT NULL, translation TEXT NOT NULL, origin VARCHAR(16) NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_by VARCHAR(180) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS plugin_imperium_i18n_translation_key ON plugin_imperium_i18n_translation (domain, locale, source_hash)');
        $this->addSql('CREATE TABLE IF NOT EXISTS plugin_imperium_i18n_contribution (id UUID NOT NULL, market_id VARCHAR(36) NOT NULL, domain VARCHAR(64) NOT NULL, locale VARCHAR(16) NOT NULL, count INT NOT NULL, status VARCHAR(16) NOT NULL, reason VARCHAR(500) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, checked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, submitted_by VARCHAR(180) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS plugin_imperium_i18n_contribution_market ON plugin_imperium_i18n_contribution (market_id)');
        // Réglages par défaut : français (langue source) et anglais, euro.
        $this->addSql("INSERT INTO plugin_imperium_i18n_settings (id, default_locale, currency, locales, revision) SELECT '019ad3a0-0000-7000-8000-00000000f018', 'fr', 'EUR', '[{\"code\":\"fr\",\"label\":\"Français\"},{\"code\":\"en\",\"label\":\"English\"}]', 1 WHERE NOT EXISTS (SELECT 1 FROM plugin_imperium_i18n_settings)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE plugin_imperium_i18n_contribution');
        $this->addSql('DROP TABLE plugin_imperium_i18n_translation');
        $this->addSql('DROP TABLE plugin_imperium_i18n_settings');
    }
}
