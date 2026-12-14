<?php

declare(strict_types=1);

namespace App\Plugin\Sdk\Files;

/**
 * Noms de fichiers et de dossiers lisibles sur le disque (« Inception (2010) », « Marion Cotillard ») : mêmes règles
 * que `validateFileName` d'ic-angular-uikit, sûrs sous Linux, macOS et Windows (partage réseau).
 */
final class FileNames
{
    public const int MAX_LENGTH = 100;
    /** Segment de chemin relatif accepté à la lecture (aucun `..`, aucun nom caché sauf ceux fournis par le plugin). */
    private const string SEGMENT = '/^(?!\.{1,2}$)[^\/\\\\:*?"<>|\x00-\x1F\x7F]{1,120}$/u';
    private const array RESERVED = ['CON', 'PRN', 'AUX', 'NUL', 'COM1', 'COM2', 'COM3', 'COM4', 'COM5', 'COM6', 'COM7', 'COM8', 'COM9', 'LPT1', 'LPT2', 'LPT3', 'LPT4', 'LPT5', 'LPT6', 'LPT7', 'LPT8', 'LPT9'];

    /** Nom lisible tiré d'un libellé ; `$fallback` s'il ne reste rien. */
    public static function sanitize(string $label, string $fallback = 'Sans titre', int $max = self::MAX_LENGTH): string
    {
        $normalized = class_exists(\Normalizer::class) ? \Normalizer::normalize($label, \Normalizer::FORM_C) : false;
        $name = \is_string($normalized) ? $normalized : $label;
        $name = (string) preg_replace('/[\/\\\\:*?"<>|\x00-\x1F\x7F]+/u', ' ', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name), " .\u{A0}");
        if (mb_strlen($name) > $max) {
            $name = rtrim(mb_substr($name, 0, $max), ' .');
        }
        if ('' === $name || \in_array(strtoupper(explode('.', $name)[0]), self::RESERVED, true)) {
            return $fallback;
        }

        return $name;
    }

    /** Premier nom libre : « Nom », « Nom (2) », « Nom (3) »… (`$taken` reçoit un nom et dit s'il est pris). */
    public static function unique(string $name, callable $taken, string $extension = ''): string
    {
        $suffix = '' === $extension ? '' : '.'.$extension;
        for ($i = 1; $i < 10_000; ++$i) {
            $candidate = 1 === $i ? $name.$suffix : $name.' ('.$i.')'.$suffix;
            if (!$taken($candidate)) {
                return $candidate;
            }
        }
        throw new \RuntimeException('Aucun nom libre.');
    }

    /** Chemin relatif sûr (segments valides, ni absolu ni `..`) ; null sinon. */
    public static function relative(?string $path): ?string
    {
        if (null === $path || '' === $path || str_starts_with($path, '/') || \strlen($path) > 1000) {
            return null;
        }
        foreach (explode('/', $path) as $segment) {
            if (1 !== preg_match(self::SEGMENT, $segment) || trim($segment) !== $segment) {
                return null;
            }
        }

        return $path;
    }
}
