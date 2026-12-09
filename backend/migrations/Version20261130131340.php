<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130131340 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tableaux de bord de l’accueil (disposition par membre et par défaut).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE dashboard_layout (id UUID NOT NULL, layout JSON NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, owner_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D50162D97E3C61F9 ON dashboard_layout (owner_id)');
        $this->addSql('ALTER TABLE dashboard_layout ADD CONSTRAINT FK_D50162D97E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE dashboard_layout DROP CONSTRAINT FK_D50162D97E3C61F9');
        $this->addSql('DROP TABLE dashboard_layout');
    }
}
