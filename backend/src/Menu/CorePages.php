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
        '/admin' => ['label' => 'Administration', 'icon' => 'settings', 'anyOf' => [
            CorePermissions::SETTINGS, CorePermissions::SMTP, CorePermissions::USERS, CorePermissions::ROLES, CorePermissions::PLUGINS, CorePermissions::MENUS,
        ]],
        '/admin/settings' => ['label' => 'Configuration du site', 'icon' => 'sliders-horizontal', 'anyOf' => [CorePermissions::SETTINGS]],
        '/admin/smtp' => ['label' => 'Envoi d’e-mails', 'icon' => 'mail', 'anyOf' => [CorePermissions::SMTP]],
        '/admin/users' => ['label' => 'Utilisateurs', 'icon' => 'users', 'anyOf' => [CorePermissions::USERS]],
        '/admin/roles' => ['label' => 'Rôles et droits', 'icon' => 'shield-check', 'anyOf' => [CorePermissions::ROLES]],
        '/admin/menus' => ['label' => 'Menus', 'icon' => 'panels-top-left', 'anyOf' => [CorePermissions::MENUS]],
        '/admin/plugins' => ['label' => 'Plugins', 'icon' => 'blocks', 'anyOf' => [CorePermissions::PLUGINS]],
    ];

    /** Icônes proposées pour les entrées de menu (déclarées côté Angular, icons.ts). */
    public const array ICONS = [
        'house', 'user', 'users', 'settings', 'sliders-horizontal', 'mail', 'shield-check', 'panels-top-left', 'blocks', 'puzzle',
        'calendar', 'message-circle', 'newspaper', 'trophy', 'gamepad-2', 'swords', 'crown', 'star', 'heart', 'book-open',
        'link', 'external-link', 'info', 'circle-help', 'bell', 'image', 'music', 'video', 'map', 'flag', 'scroll-text', 'languages', 'globe', 'share-2', 'download', 'folder-open',
    ];
}
