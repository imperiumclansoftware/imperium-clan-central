<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Menu\CorePages;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Icônes des menus : noms Lucide remplacés par les noms Font Awesome.';
    }

    public function up(Schema $schema): void
    {
        foreach (CorePages::LEGACY_ICONS as $lucide => $fa) {
            if ($lucide !== $fa) {
                $this->addSql('UPDATE menu_item SET icon = :fa WHERE icon = :lucide', ['fa' => $fa, 'lucide' => $lucide]);
            }
        }
        // Icône inconnue (ni Font Awesome proposée, ni ancien nom) : pièce de puzzle, comme à l'affichage.
        $this->addSql(
            'UPDATE menu_item SET icon = :default WHERE icon IS NOT NULL AND icon NOT IN (:icons)',
            ['default' => 'puzzle-piece', 'icons' => CorePages::ICONS],
            ['icons' => ArrayParameterType::STRING],
        );
    }

    public function down(Schema $schema): void
    {
        foreach (CorePages::LEGACY_ICONS as $lucide => $fa) {
            if ($lucide !== $fa) {
                $this->addSql('UPDATE menu_item SET icon = :lucide WHERE icon = :fa', ['fa' => $fa, 'lucide' => $lucide]);
            }
        }
    }
}
