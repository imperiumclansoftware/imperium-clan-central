<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Entity;

enum TranslationOrigin: string
{
    /** Saisie dans l'outil de traduction de cette instance (seule origine partageable sur le market). */
    case Manual = 'manual';
    /** Importée d'un paquet validé par la modération du market. */
    case Market = 'market';
}
