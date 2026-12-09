<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\InstalledPlugin;
use App\I18n\Translator;

/** Plugin actif vu par l'interface : de quoi charger son remote Native Federation et placer ses pages. */
final readonly class ActivePluginOutput
{
    /**
     * @param list<array{label: string, path: string, icon: string|null, permission: string|null}> $menu
     * @param list<array<string, mixed>>                                                           $widgets
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        /** feature : pages /p/{id} ; admin : pages /admin/p/{id} */
        public string $type,
        public string $remoteEntry,
        /** Module des pages (null : remote qui ne fournit que des widgets). */
        public ?string $exposedModule,
        public array $menu,
        /** Module exposé des widgets de tableau de bord (null : aucun widget). */
        public ?string $widgetsModule = null,
        /** Widgets (titre et description traduits, droit en code complet). */
        public array $widgets = [],
    ) {
    }

    public static function fromEntity(InstalledPlugin $plugin, ?Translator $translator = null): ?self
    {
        $domain = $plugin->getPluginId();
        $t = static fn (string $text): string => $translator?->trans($text, [], $domain) ?? $text;
        $frontend = $plugin->getFrontend();
        if (null === $frontend) {
            return null;
        }

        return new self(
            $plugin->getPluginId(),
            $t($plugin->getName()),
            $plugin->getVersion(),
            $plugin->getType()->value,
            \sprintf('/api/plugin-assets/%s/%s/%s', $plugin->getPluginId(), $plugin->getVersion(), $frontend['remoteEntry']),
            $frontend['exposedModule'],
            array_map(static fn (array $m): array => [
                'label' => $t($m['label']),
                'path' => $m['path'],
                'icon' => $m['icon'] ?? null,
                'permission' => $m['permission'] ?? null,
            ], $frontend['menu']),
            $frontend['widgetsModule'] ?? null,
            array_map(static fn (array $w): array => [
                ...$w,
                'title' => \is_string($w['title'] ?? null) ? $t($w['title']) : '',
                'description' => \is_string($w['description'] ?? null) ? $t($w['description']) : '',
            ], $frontend['widgets'] ?? []),
        );
    }
}
