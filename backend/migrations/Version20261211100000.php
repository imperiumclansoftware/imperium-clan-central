<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Market configuré depuis l’interface : adresse et clés de signature approuvées.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE marketplace_settings (id UUID NOT NULL, url VARCHAR(255) NOT NULL, trusted_keys JSON NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE marketplace_settings');
    }
}
