<?php

declare(strict_types=1);

namespace App\Entity;

enum MenuItemKind: string
{
    /** Page du cœur (liste blanche App\Menu\CorePages) */
    case Page = 'page';
    /** Page d'un plugin : /p/{pluginId}/{chemin} */
    case Plugin = 'plugin';
    /** Lien externe https:// (ouvert dans un nouvel onglet) */
    case Url = 'url';
}
