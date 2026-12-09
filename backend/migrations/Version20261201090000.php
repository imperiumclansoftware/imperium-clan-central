<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dépendances entre plugins : plugins requis par la version installée (ADR 0010).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE installed_plugin ADD dependencies JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE installed_plugin DROP dependencies');
    }
}
