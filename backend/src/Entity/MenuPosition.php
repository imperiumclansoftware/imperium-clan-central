<?php

declare(strict_types=1);

namespace App\Entity;

enum MenuPosition: string
{
    /** Menu principal, dans la barre du haut */
    case Header = 'header';
    /** Menu secondaire, colonne de gauche */
    case Left = 'left';
    /** Menu alternatif, colonne de droite */
    case Right = 'right';
    /** Pied de page */
    case Footer = 'footer';
}
