<?php

declare(strict_types=1);

namespace App\Settings;

/** Thèmes fournis par ic-angular-uikit (liste blanche : toute autre valeur est refusée). */
final class Themes
{
    /** @i18n libellés traduisibles (domaine core) — @var array<string, string> nom → libellé */
    public const array ALL = [
        'imperium-dark' => 'Imperium (sombre)',
        'light' => 'Clair',
        'dark' => 'Sombre',
        'system' => 'Selon le système (clair ou sombre)',
        'season-light' => 'Saisons (clair)',
        'season-dark' => 'Saisons (sombre)',
    ];

    public static function exists(string $theme): bool
    {
        return \array_key_exists($theme, self::ALL);
    }
}
