<?php

declare(strict_types=1);

namespace App\Access;

use App\Entity\MenuItem;
use App\Entity\MenuItemKind;
use App\Entity\MenuPosition;
use App\Entity\Permission;
use App\Entity\Role;
use App\I18n\Translator;
use App\Plugin\Manifest\PluginManifest;
use App\Repository\InstalledPluginRepository;
use App\Repository\MenuItemRepository;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use App\Settings\SettingsStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Initialisation idempotente (bin/console app:setup, lancé au démarrage du conteneur) :
 * droits du cœur, rôles système, menus par défaut, réglages, droits et menus des plugins installés.
 */
final readonly class Setup
{
    public function __construct(
        private PermissionRepository $permissions,
        private RoleRepository $roles,
        private MenuItemRepository $menus,
        private InstalledPluginRepository $installed,
        private PluginAccessSync $pluginAccess,
        private SettingsStore $settings,
        private EntityManagerInterface $em,
        #[Autowire('%app.plugins_dir%')] private string $pluginsDir,
    ) {
    }

    public function run(): void
    {
        $existing = [];
        foreach ($this->permissions->findBySource(Permission::CORE) as $permission) {
            $existing[$permission->getCode()] = $permission;
        }
        foreach (CorePermissions::ALL as $code => [$label, $description]) {
            if (isset($existing[$code])) {
                $existing[$code]->describe($label, $description);
            } else {
                $this->em->persist(new Permission($code, $label, $description, Permission::CORE));
            }
        }

        if (null === $this->roles->findOneByCode(Role::ADMIN)) {
            $this->em->persist(new Role(Role::ADMIN, Translator::mark('Administrateur'), Translator::mark('Tous les droits, y compris ceux des plugins installés plus tard.'), system: true, allPermissions: true));
        }
        $member = $this->roles->findOneByCode(Role::MEMBER);
        if (null === $member) {
            $this->em->persist(new Role(Role::MEMBER, Translator::mark('Utilisateur'), Translator::mark('Rôle attribué aux nouveaux comptes.'), system: true));
        } elseif ('Membre' === $member->getName()) {
            // Renommé « Utilisateur » (2026-11-30) ; ses droits sont conservés.
            $member->update('Utilisateur', $member->getDescription(), $member->getPermissions());
        }
        if (null === $this->roles->findOneByCode(Role::REFERENT)) {
            $this->em->persist(new Role(Role::REFERENT, Translator::mark('Référent fonctionnel'), Translator::mark('Référent d’un domaine fonctionnel : droits à choisir (ceux des plugins, par exemple).'), system: true));
        }

        if ([] === $this->menus->findAll()) {
            $home = new MenuItem(MenuPosition::Header, 'Accueil', MenuItemKind::Page, '/', 'house', null, 'core');
            $home->place(MenuPosition::Header, 1);
            $this->em->persist($home);
            // L'Administration est dans le menu utilisateur (en haut à droite), pas dans les menus du site.
        }
        $this->em->flush();
        $this->settings->site();
        $this->settings->smtp();

        foreach ($this->installed->findAllOrdered() as $plugin) {
            $manifest = $this->pluginsDir.'/'.$plugin->getPluginId().'/'.$plugin->getVersion().'/plugin.json';
            if (is_file($manifest)) {
                $parsed = PluginManifest::fromFile($manifest);
                $plugin->applyManifest($parsed); // type et pages au format courant
                $this->em->flush();
                $this->pluginAccess->sync($parsed);
            }
        }
    }
}
