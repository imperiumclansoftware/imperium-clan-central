<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Plugin\InvalidPluginException;

/**
 * Validation serveur d'une disposition de tableau de bord reçue du navigateur (jamais stockée telle quelle) :
 * grille de 12 colonnes, 50 widgets au plus, identifiants et types restreints, tailles bornées,
 * réglages = objet JSON simple de 4 Ko au plus. Les types inconnus sont gardés (plugin peut-être désactivé) :
 * l'interface les écarte à l'affichage.
 */
final class LayoutValidator
{
    public const int COLUMNS = 12;
    private const int MAX_ITEMS = 50;
    private const int MAX_CONFIG_BYTES = 4096;

    /** @return array{version: int, columns: int, items: list<array<string, mixed>>} */
    public static function validate(mixed $layout): array
    {
        if (!\is_array($layout) || 1 !== ($layout['version'] ?? null) || !\is_array($layout['items'] ?? null) || !array_is_list($layout['items'])) {
            throw new InvalidPluginException('Disposition invalide.');
        }
        if (\count($layout['items']) > self::MAX_ITEMS) {
            throw new InvalidPluginException('Disposition invalide : 50 widgets au plus.');
        }
        $items = [];
        $ids = [];
        foreach ($layout['items'] as $item) {
            $items[] = self::item($item, $ids);
        }

        return ['version' => 1, 'columns' => self::COLUMNS, 'items' => $items];
    }

    /**
     * @param array<string, true> $ids
     *
     * @return array<string, mixed>
     */
    private static function item(mixed $item, array &$ids): array
    {
        $int = static fn (mixed $v, int $min, int $max): ?int => \is_int($v) && $v >= $min && $v <= $max ? $v : null;
        if (!\is_array($item)) {
            throw new InvalidPluginException('Disposition invalide.');
        }
        $id = $item['id'] ?? null;
        $type = $item['type'] ?? null;
        $x = $int($item['x'] ?? null, 0, self::COLUMNS - 1);
        $y = $int($item['y'] ?? null, 0, 1000);
        $w = $int($item['w'] ?? null, 1, self::COLUMNS);
        $h = $int($item['h'] ?? null, 1, 24);
        if (!\is_string($id) || 1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) || isset($ids[$id])
            || !\is_string($type) || 1 !== preg_match('/^[A-Za-z0-9_-]{1,100}$/', $type)
            || null === $x || null === $y || null === $w || null === $h || $x + $w > self::COLUMNS) {
            throw new InvalidPluginException('Disposition invalide : widget mal formé.');
        }
        $ids[$id] = true;
        $out = ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];

        $title = $item['title'] ?? null;
        if (null !== $title) {
            if (!\is_string($title) || mb_strlen($title) > 80 || 1 === preg_match('/[\x00-\x1F\x7F]/u', $title)) {
                throw new InvalidPluginException('Disposition invalide : titre de widget.');
            }
            $out['title'] = $title;
        }
        $config = $item['config'] ?? null;
        if (null !== $config) {
            $encoded = \is_array($config) && ([] === $config || !array_is_list($config)) ? json_encode($config, \JSON_THROW_ON_ERROR) : false;
            if (false === $encoded || \strlen($encoded) > self::MAX_CONFIG_BYTES || self::depth($config) > 4) {
                throw new InvalidPluginException('Disposition invalide : réglages de widget (objet JSON de 4 Ko au plus).');
            }
            $out['config'] = $config;
        }

        return $out;
    }

    private static function depth(mixed $value, int $level = 1): int
    {
        if (!\is_array($value)) {
            return $level - 1;
        }
        $max = $level;
        foreach ($value as $child) {
            $max = max($max, self::depth($child, $level + 1));
        }

        return $max;
    }
}
