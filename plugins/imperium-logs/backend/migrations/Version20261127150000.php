<?php

declare(strict_types=1);

namespace Plugin\Imperium\Logs\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'imperium.logs : journaux et réglages de journalisation.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS plugin_imperium_logs_entry (id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, level SMALLINT NOT NULL, level_name VARCHAR(16) NOT NULL, channel VARCHAR(64) NOT NULL, message TEXT NOT NULL, context TEXT DEFAULT NULL, request_method VARCHAR(8) DEFAULT NULL, request_path VARCHAR(255) DEFAULT NULL, user_identifier VARCHAR(180) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IF NOT EXISTS plugin_imperium_logs_entry_created ON plugin_imperium_logs_entry (created_at)');
        $this->addSql('CREATE INDEX IF NOT EXISTS plugin_imperium_logs_entry_level ON plugin_imperium_logs_entry (level, created_at)');
        $this->addSql('CREATE INDEX IF NOT EXISTS plugin_imperium_logs_entry_channel ON plugin_imperium_logs_entry (channel)');
        $this->addSql('CREATE TABLE IF NOT EXISTS plugin_imperium_logs_settings (id UUID NOT NULL, min_level SMALLINT NOT NULL, retention_days SMALLINT NOT NULL, excluded_channels JSON NOT NULL, quiet_channels JSON NOT NULL, last_purge_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        // Réglages par défaut : info et plus ; canaux bavards à partir de warning ; 30 jours de conservation.
        $this->addSql("INSERT INTO plugin_imperium_logs_settings (id, min_level, retention_days, excluded_channels, quiet_channels) SELECT '019abc00-0000-7000-8000-00000000f001', 200, 30, '[\"deprecation\"]', '[\"request\",\"messenger\",\"http_client\",\"cache\",\"php\"]' WHERE NOT EXISTS (SELECT 1 FROM plugin_imperium_logs_settings)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE plugin_imperium_logs_entry');
        $this->addSql('DROP TABLE plugin_imperium_logs_settings');
    }
}
