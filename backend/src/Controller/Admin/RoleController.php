<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Access\AccessPolicy;
use App\Access\CorePermissions;
use App\Controller\ApiErrors;
use App\Dto\Admin\RoleInput;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Repository\InstalledPluginRepository;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** Rôles et catalogue des droits (cœur + plugins installés). */
#[Route('/api/admin')]
final class RoleController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly RoleRepository $roles,
        private readonly PermissionRepository $permissions,
        private readonly UserRepository $users,
        private readonly InstalledPluginRepository $plugins,
        private readonly AccessPolicy $policy,
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
    ) {
    }

    /** Droits groupés par origine. Accessible aussi aux gestionnaires de comptes (choix des rôles). */
    #[Route('/permissions', name: 'admin_permission_list', methods: ['GET'])]
    public function permissions(): JsonResponse
    {
        $this->denyUnlessAny([CorePermissions::ROLES, CorePermissions::USERS]);
        $names = ['core' => 'Imperium Clan Central'];
        foreach ($this->plugins->findAllOrdered() as $plugin) {
            $names[$plugin->getPluginId()] = $plugin->getName();
        }

        $groups = [];
        foreach ($this->permissions->findAllOrdered() as $permission) {
            $source = $permission->getSource();
            $groups[$source] ??= ['source' => $source, 'name' => $this->trans($names[$source] ?? $source, [], $source), 'permissions' => []];
            $groups[$source]['permissions'][] = [
                'code' => $permission->getCode(),
                'label' => $this->trans($permission->getLabel(), [], $source),
                'description' => $this->trans($permission->getDescription(), [], $source),
            ];
        }
        uksort($groups, static fn (string $a, string $b): int => ('core' === $b) <=> ('core' === $a) ?: strcmp($a, $b));

        return $this->json(array_values($groups));
    }

    #[Route('/roles', name: 'admin_role_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $this->denyUnlessAny([CorePermissions::ROLES, CorePermissions::USERS]);

        return $this->json(array_map($this->output(...), $this->roles->findAllOrdered()));
    }

    #[Route('/roles', name: 'admin_role_create', methods: ['POST'])]
    #[IsGranted(CorePermissions::ROLES)]
    public function create(#[CurrentUser] User $actor, #[MapRequestPayload] RoleInput $input): JsonResponse
    {
        $permissions = $this->resolve($actor, $input->permissions);
        if (!\is_array($permissions)) {
            return $permissions;
        }
        $code = 'r-'.strtolower((string) (new AsciiSlugger('fr'))->slug($input->name)).'-'.bin2hex(random_bytes(3));
        $role = new Role(substr($code, 0, 64), trim($input->name), trim($input->description));
        $role->update(trim($input->name), trim($input->description), $permissions);
        $this->em->persist($role);
        $this->em->flush();
        $this->audit->info('Rôle créé.', ['role' => $role->getCode(), 'by' => (string) $actor->getId(), 'permissions' => $input->permissions]);

        return $this->json($this->output($role), Response::HTTP_CREATED);
    }

    #[Route('/roles/{id}', name: 'admin_role_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted(CorePermissions::ROLES)]
    public function update(#[CurrentUser] User $actor, Role $role, #[MapRequestPayload] RoleInput $input): JsonResponse
    {
        if ($role->hasAllPermissions()) {
            return $this->error('Le rôle Administrateur a tous les droits et ne se modifie pas.', Response::HTTP_CONFLICT);
        }
        if ($role->isProvidedByPlugin()) {
            return $this->error('Ce rôle est fourni par un plugin : ses droits suivent les versions du plugin. Créez un rôle pour un autre ensemble de droits.', Response::HTTP_CONFLICT);
        }
        $permissions = $this->resolve($actor, $input->permissions);
        if (!\is_array($permissions)) {
            return $permissions;
        }
        $before = array_map(static fn (Permission $p): string => $p->getCode(), $role->getPermissions());
        $role->update($role->isSystem() ? $role->getName() : trim($input->name), trim($input->description), $permissions);
        $this->em->flush();
        $this->audit->info('Rôle modifié.', ['role' => $role->getCode(), 'by' => (string) $actor->getId(), 'before' => $before, 'after' => $input->permissions]);

        return $this->json($this->output($role));
    }

    #[Route('/roles/{id}', name: 'admin_role_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted(CorePermissions::ROLES)]
    public function delete(#[CurrentUser] User $actor, Role $role): Response
    {
        if ($role->isSystem()) {
            return $this->error('Un rôle système ne peut pas être supprimé.', Response::HTTP_CONFLICT);
        }
        $this->audit->info('Rôle supprimé.', ['role' => $role->getCode(), 'by' => (string) $actor->getId()]);
        $this->em->remove($role);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * @param list<string> $codes
     *
     * @return list<Permission>|JsonResponse
     */
    private function resolve(User $actor, array $codes): array|JsonResponse
    {
        $codes = array_values(array_unique($codes));
        $permissions = $this->permissions->findByCodes($codes);
        if (\count($permissions) !== \count($codes)) {
            return $this->error('Droit inconnu.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!$this->policy->canGrantPermissions($actor, $codes)) {
            return $this->error('Vous ne pouvez pas accorder un droit que vous n’avez pas.', Response::HTTP_FORBIDDEN);
        }

        return $permissions;
    }

    private function sourceName(string $source): ?string
    {
        return Role::CORE === $source ? null : $this->trans($this->plugins->findOneByPluginId($source)?->getName() ?? $source, [], $source);
    }

    /** @param list<string> $codes */
    private function denyUnlessAny(array $codes): void
    {
        foreach ($codes as $code) {
            if ($this->isGranted($code)) {
                return;
            }
        }
        throw $this->createAccessDeniedException();
    }

    /** @return array<string, mixed> */
    private function output(Role $role): array
    {
        return [
            'id' => (string) $role->getId(),
            // Rôles système et rôles des plugins : textes traduisibles ; rôles créés par un administrateur : tels quels.
            'name' => $role->isSystem() ? $this->trans($role->getName(), [], $role->getSource()) : $role->getName(),
            'description' => $role->isSystem() ? $this->trans($role->getDescription(), [], $role->getSource()) : $role->getDescription(),
            'system' => $role->isSystem(),
            'source' => $role->getSource(),
            'sourceName' => $this->sourceName($role->getSource()),
            'allPermissions' => $role->hasAllPermissions(),
            'permissions' => array_map(static fn (Permission $p): string => $p->getCode(), $role->getPermissions()),
            'users' => $this->users->countWithRole($role),
        ];
    }
}
