<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130072337 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Langue choisie par l’utilisateur ; paramètres des erreurs d’opérations (traduction).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_user ADD locale VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE plugin_operation ADD error_parameters JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_user DROP locale');
        $this->addSql('ALTER TABLE plugin_operation DROP error_parameters');
    }
}
