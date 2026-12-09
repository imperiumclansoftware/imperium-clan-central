<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Catalog;

/** Paramètres nommés {nom} : une traduction doit reprendre exactement ceux du texte source. */
final class Placeholders
{
    /** @return list<string> */
    public static function of(string $text): array
    {
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $text, $m);
        $names = array_values(array_unique($m[1]));
        sort($names);

        return $names;
    }

    public static function match(string $source, string $translation): bool
    {
        return self::of($source) === self::of($translation);
    }
}
