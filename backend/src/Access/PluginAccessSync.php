<?php

declare(strict_types=1);

namespace App\Access;

use App\Entity\MenuItem;
use App\Entity\MenuItemKind;
use App\Entity\MenuPosition;
use App\Entity\Permission;
use App\Entity\Role;
use App\Menu\CorePages;
use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Manifest\PluginType;
use App\Repository\MenuItemRepository;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Droits et entrées de menu apportés par un plugin :
 * - installation / mise à jour : création des nouveaux, mise à jour des libellés, retrait de ceux qui ont disparu ;
 * - désinstallation : retrait de tous (y compris des rôles qui les accordaient).
 * La position et l'ordre choisis par un administrateur pour une entrée de menu existante sont conservés.
 */
final readonly class PluginAccessSync
{
    public function __construct(
        private PermissionRepository $permissions,
        private RoleRepository $roles,
        private MenuItemRepository $menus,
        private EntityManagerInterface $em,
        #[Autowire(service: 'monolog.logger.security')] private LoggerInterface $audit,
    ) {
    }

    public function sync(PluginManifest $manifest): void
    {
        $existing = [];
        foreach ($this->permissions->findBySource($manifest->id) as $permission) {
            $existing[$permission->getCode()] = $permission;
        }
        foreach ($manifest->permissions as $declared) {
            $code = $manifest->permissionCode($declared->code);
            if (isset($existing[$code])) {
                $existing[$code]->describe($declared->label, $declared->description);
                unset($existing[$code]);
            } else {
                $this->em->persist(new Permission($code, $declared->label, $declared->description, $manifest->id));
                $this->audit->info('Droit de plugin importé.', ['permission' => $code]);
            }
        }
        foreach ($existing as $obsolete) {
            $this->removePermission($obsolete);
        }

        $menuItems = [];
        foreach ($this->menus->findBySource($manifest->id) as $item) {
            $menuItems[$item->getTarget()] = $item;
        }
        $order = $this->menus->nextOrder(MenuPosition::Left);
        // Seules les fonctionnalités entrent dans les menus du site : les pages d'un plugin d'administration
        // sont listées dans l'Administration, un service n'a pas de page.
        $menuItemsToCreate = PluginType::Feature === $manifest->type ? $manifest->menu : [];
        foreach ($menuItemsToCreate as $declared) {
            $target = $manifest->id.('' !== $declared->path ? '/'.$declared->path : '');
            $icon = null !== $declared->icon && \in_array($declared->icon, CorePages::ICONS, true) ? $declared->icon : 'puzzle';
            $permission = null !== $declared->permission ? $manifest->permissionCode($declared->permission) : null;
            if (isset($menuItems[$target])) {
                $item = $menuItems[$target];
                $item->update($item->getPosition(), $declared->label, MenuItemKind::Plugin, $target, $icon, $permission, $item->isEnabled());
                unset($menuItems[$target]);
            } else {
                $item = new MenuItem(MenuPosition::Left, $declared->label, MenuItemKind::Plugin, $target, $icon, $permission, $manifest->id);
                $item->place(MenuPosition::Left, $order++);
                $this->em->persist($item);
            }
        }
        foreach ($menuItems as $obsolete) {
            $this->em->remove($obsolete);
        }

        // Rôles du plugin : créés, mis à jour (nom, description, droits) ou retirés selon le manifeste.
        $this->em->flush(); // les nouveaux droits doivent exister pour être attribués
        $roles = [];
        foreach ($this->roles->findBySource($manifest->id) as $role) {
            $roles[$role->getCode()] = $role;
        }
        foreach ($manifest->roles as $declared) {
            $code = $manifest->roleCode($declared->code);
            $permissions = $this->permissions->findByCodes(array_map($manifest->permissionCode(...), $declared->permissions));
            $role = $roles[$code] ?? null;
            if (null === $role) {
                $role = new Role($code, $declared->name, $declared->description, system: true, source: $manifest->id);
                $this->em->persist($role);
                $this->audit->info('Rôle de plugin importé.', ['role' => $code]);
            }
            $role->update($declared->name, $declared->description, $permissions);
            unset($roles[$code]);
        }
        foreach ($roles as $obsolete) {
            $this->em->remove($obsolete);
            $this->audit->info('Rôle de plugin retiré.', ['role' => $obsolete->getCode()]);
        }

        $this->em->flush();
    }

    public function remove(string $pluginId): void
    {
        foreach ($this->permissions->findBySource($pluginId) as $permission) {
            $this->removePermission($permission);
        }
        foreach ($this->menus->findBySource($pluginId) as $item) {
            $this->em->remove($item);
        }
        foreach ($this->roles->findBySource($pluginId) as $role) {
            $this->em->remove($role); // retiré aussi des comptes qui l'avaient (clé étrangère en cascade)
            $this->audit->info('Rôle de plugin retiré.', ['role' => $role->getCode()]);
        }
        $this->em->flush();
    }

    private function removePermission(Permission $permission): void
    {
        foreach ($this->roles->findAll() as $role) {
            $role->removePermission($permission);
        }
        $this->em->remove($permission);
        $this->audit->info('Droit de plugin retiré.', ['permission' => $permission->getCode()]);
    }
}
