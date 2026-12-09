<?php

declare(strict_types=1);

namespace App\Access;

/** Droits du cœur, créés par app:setup. Les plugins ajoutent les leurs (plugin.json → permissions). */
final class CorePermissions
{
    public const string SETTINGS = 'core.settings.manage';
    public const string SMTP = 'core.smtp.manage';
    public const string USERS = 'core.users.manage';
    public const string ROLES = 'core.roles.manage';
    public const string PLUGINS = 'core.plugins.manage';
    public const string MENUS = 'core.menus.manage';
    public const string DOCS = 'core.docs.view';

    /** @i18n libellés traduisibles (domaine core) — @var array<string, array{string, string}> code → [libellé, description] */
    public const array ALL = [
        self::SETTINGS => ['Configurer le site', 'Nom du site, thème par défaut et thèmes proposés aux utilisateurs.'],
        self::SMTP => ['Configurer l’envoi d’e-mails', 'Serveur SMTP et adresse d’expédition.'],
        self::USERS => ['Gérer les utilisateurs', 'Créer, modifier, désactiver ou supprimer des comptes et leur attribuer des rôles.'],
        self::ROLES => ['Gérer les rôles et les droits', 'Créer des rôles et choisir leurs droits.'],
        self::PLUGINS => ['Gérer les plugins', 'Installer, mettre à jour, activer, désactiver ou désinstaller des plugins.'],
        self::MENUS => ['Configurer les menus', 'Entrées et position des menus (haut, gauche, droite, pied de page).'],
        self::DOCS => ['Consulter la documentation technique', 'Documentation des plugins installés : API, droits, rôles, services et composants.'],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::ALL);
    }
}
