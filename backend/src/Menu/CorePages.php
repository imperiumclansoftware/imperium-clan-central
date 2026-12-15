<?php

declare(strict_types=1);

namespace App\Menu;

use App\Access\CorePermissions;

/**
 * Pages du cœur proposées dans la configuration des menus (liste blanche : une entrée « page » ne peut
 * pointer que vers l'une d'elles). Une page n'est affichée que si l'utilisateur a l'un des droits listés.
 */
final class CorePages
{
    /** @i18n libellés traduisibles (domaine core) — @var array<string, array{label: string, icon: string, anyOf: list<string>}> */
    public const array ALL = [
        '/' => ['label' => 'Accueil', 'icon' => 'house', 'anyOf' => []],
        '/account' => ['label' => 'Mon compte', 'icon' => 'user', 'anyOf' => []],
        '/docs' => ['label' => 'Documentation technique', 'icon' => 'book-open', 'anyOf' => [CorePermissions::DOCS]],
        '/admin' => ['label' => 'Administration', 'icon' => 'gear', 'anyOf' => [
            CorePermissions::SETTINGS, CorePermissions::SMTP, CorePermissions::USERS, CorePermissions::ROLES, CorePermissions::PLUGINS, CorePermissions::MENUS,
        ]],
        '/admin/settings' => ['label' => 'Configuration du site', 'icon' => 'sliders', 'anyOf' => [CorePermissions::SETTINGS]],
        '/admin/smtp' => ['label' => 'Envoi d’e-mails', 'icon' => 'envelope', 'anyOf' => [CorePermissions::SMTP]],
        '/admin/users' => ['label' => 'Utilisateurs', 'icon' => 'users', 'anyOf' => [CorePermissions::USERS]],
        '/admin/roles' => ['label' => 'Rôles et droits', 'icon' => 'shield-halved', 'anyOf' => [CorePermissions::ROLES]],
        '/admin/menus' => ['label' => 'Menus', 'icon' => 'table-columns', 'anyOf' => [CorePermissions::MENUS]],
        '/admin/plugins' => ['label' => 'Plugins', 'icon' => 'cubes', 'anyOf' => [CorePermissions::PLUGINS]],
    ];

    /** Icônes Font Awesome proposées pour les entrées de menu (déclarées côté Angular, core/icons.ts). */
    public const array ICONS = [
        'house', 'user', 'users', 'gear', 'sliders', 'envelope', 'shield-halved', 'table-columns', 'cubes', 'puzzle-piece',
        'calendar', 'comment', 'newspaper', 'trophy', 'gamepad', 'hand-fist', 'crown', 'star', 'heart', 'book-open',
        'link', 'arrow-up-right-from-square', 'circle-info', 'circle-question', 'bell', 'image', 'music', 'video', 'map', 'flag',
        'scroll', 'language', 'globe', 'share-nodes', 'download', 'folder-open', 'clapperboard', 'film',
    ];

    /**
     * Anciens noms Lucide (cœur ≤ 0.1.9 : menus enregistrés, plugin.json publiés) → nom Font Awesome.
     * Garder en phase avec LUCIDE_TO_FA (core/icons.ts).
     */
    public const array LEGACY_ICONS = [
        'arrow-down' => 'arrow-down',
        'arrow-right-left' => 'right-left',
        'arrow-up' => 'arrow-up',
        'ban' => 'ban',
        'bell' => 'bell',
        'blocks' => 'cubes',
        'book-open' => 'book-open',
        'calendar' => 'calendar',
        'check' => 'check',
        'circle-alert' => 'circle-exclamation',
        'circle-help' => 'circle-question',
        'clapperboard' => 'clapperboard',
        'copy' => 'copy',
        'crown' => 'crown',
        'download' => 'download',
        'external-link' => 'arrow-up-right-from-square',
        'eye' => 'eye',
        'film' => 'film',
        'flag' => 'flag',
        'folder-open' => 'folder-open',
        'gamepad-2' => 'gamepad',
        'globe' => 'globe',
        'grip-vertical' => 'grip-vertical',
        'heart' => 'heart',
        'house' => 'house',
        'image' => 'image',
        'info' => 'circle-info',
        'key-round' => 'key',
        'languages' => 'language',
        'link' => 'link',
        'log-in' => 'right-to-bracket',
        'log-out' => 'right-from-bracket',
        'mail' => 'envelope',
        'map' => 'map',
        'menu' => 'bars',
        'message-circle' => 'comment',
        'music' => 'music',
        'newspaper' => 'newspaper',
        'package' => 'box',
        'palette' => 'palette',
        'panels-top-left' => 'table-columns',
        'pencil' => 'pencil',
        'plug' => 'plug',
        'plus' => 'plus',
        'power' => 'toggle-on',
        'power-off' => 'toggle-off',
        'puzzle' => 'puzzle-piece',
        'refresh-cw' => 'rotate',
        'rotate-ccw' => 'rotate-left',
        'save' => 'floppy-disk',
        'scroll-text' => 'scroll',
        'search' => 'magnifying-glass',
        'send' => 'paper-plane',
        'settings' => 'gear',
        'share-2' => 'share-nodes',
        'shield-check' => 'shield-halved',
        'sliders-horizontal' => 'sliders',
        'star' => 'star',
        'store' => 'store',
        'swords' => 'hand-fist',
        'trash-2' => 'trash-can',
        'trophy' => 'trophy',
        'upload' => 'upload',
        'user' => 'user',
        'user-plus' => 'user-plus',
        'users' => 'users',
        'video' => 'video',
        'x' => 'xmark',
    ];

    /** Icône de menu valide : nom Font Awesome proposé, ou ancien nom Lucide converti ; null sinon. */
    public static function icon(?string $name): ?string
    {
        if (null === $name) {
            return null;
        }
        if (\in_array($name, self::ICONS, true)) {
            return $name;
        }
        $mapped = self::LEGACY_ICONS[$name] ?? null;

        return null !== $mapped && \in_array($mapped, self::ICONS, true) ? $mapped : null;
    }
}
