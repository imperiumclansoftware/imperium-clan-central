<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130070102 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Origine des rôles (cœur ou plugin), codes de rôle plus longs (rôles des plugins).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_role ADD source VARCHAR(64) DEFAULT \'core\' NOT NULL');
        $this->addSql('ALTER TABLE app_role ALTER code TYPE VARCHAR(140)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_role DROP source');
        $this->addSql('ALTER TABLE app_role ALTER code TYPE VARCHAR(64)');
    }
}
