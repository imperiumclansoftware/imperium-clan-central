<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dépendances facultatives des plugins installés (ADR 0012).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE installed_plugin ADD optional_dependencies JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE installed_plugin DROP optional_dependencies');
    }
}
