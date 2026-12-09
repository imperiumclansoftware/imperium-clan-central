<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Access\AccessPolicy;
use App\Access\CorePermissions;
use App\Controller\ApiErrors;
use App\Dto\Admin\PasswordInput;
use App\Dto\Admin\UserCreateInput;
use App\Dto\Admin\UserUpdateInput;
use App\Entity\Role;
use App\Entity\User;
use App\Repository\RoleRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Gestion des comptes. Règles anti-élévation : App\Access\AccessPolicy. */
#[Route('/api/admin/users')]
#[IsGranted(CorePermissions::USERS)]
final class UserController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly AccessPolicy $policy,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
    ) {
    }

    #[Route('', name: 'admin_user_list', methods: ['GET'])]
    public function list(#[MapQueryParameter] string $q = '', #[MapQueryParameter] int $page = 1, #[MapQueryParameter] int $size = 25): JsonResponse
    {
        $result = $this->users->search($q, $page, $size);

        return $this->json(['items' => array_map($this->output(...), $result['items']), 'total' => $result['total'], 'page' => max(1, $page)]);
    }

    #[Route('', name: 'admin_user_create', methods: ['POST'])]
    public function create(#[CurrentUser] User $actor, #[MapRequestPayload] UserCreateInput $input): JsonResponse
    {
        if (null !== $this->users->findOneBy(['email' => mb_strtolower($input->email)])) {
            return $this->error('Un compte existe déjà avec cette adresse.', Response::HTTP_CONFLICT);
        }
        $roles = $this->assignableRoles($actor, $input->roleIds);
        if (null === $roles) {
            return $this->forbidden('Vous ne pouvez pas attribuer l’un de ces rôles.');
        }

        $user = new User(mb_strtolower($input->email));
        $user->setDisplayName(trim($input->displayName));
        $user->setPassword($this->hasher->hashPassword($user, $input->password));
        $user->setAccessRoles([] !== $roles ? $roles : array_filter([$this->roles->findOneByCode(Role::MEMBER)]));
        $this->em->persist($user);
        $this->em->flush();
        $this->audit->info('Compte créé.', ['user' => (string) $user->getId(), 'by' => (string) $actor->getId(), 'roles' => $this->roleCodes($user)]);

        return $this->json($this->output($user), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'admin_user_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    public function update(#[CurrentUser] User $actor, User $user, #[MapRequestPayload] UserUpdateInput $input): JsonResponse
    {
        if (!$this->policy->canManageUser($actor, $user)) {
            return $this->forbidden('Seul un administrateur peut modifier un administrateur.');
        }
        $roles = $this->assignableRoles($actor, $input->roleIds, $user);
        if (null === $roles) {
            return $this->forbidden('Vous ne pouvez pas attribuer l’un de ces rôles.');
        }
        if ($user->getId()->equals($actor->getId()) && (!$input->enabled || $this->roleCodes($user) !== $this->codesOf($roles))) {
            return $this->error('Vous ne pouvez pas désactiver votre propre compte ni changer vos propres rôles.', Response::HTTP_CONFLICT);
        }

        $wasAdmin = $user->isEnabled() && \in_array('ROLE_ADMIN', $user->getRoles(), true);
        $before = $this->roleCodes($user);
        $user->setDisplayName(trim($input->displayName));
        $user->setEnabled($input->enabled);
        $user->setAccessRoles($roles);
        $isAdmin = $user->isEnabled() && \in_array('ROLE_ADMIN', $user->getRoles(), true);
        if ($wasAdmin && !$isAdmin && $this->users->countActiveAdministrators() <= 1) {
            $this->em->refresh($user);

            return $this->error('Il doit rester au moins un administrateur actif.', Response::HTTP_CONFLICT);
        }
        $this->em->flush();
        $this->audit->info('Compte modifié.', ['user' => (string) $user->getId(), 'by' => (string) $actor->getId(), 'enabled' => $user->isEnabled(), 'roles_before' => $before, 'roles_after' => $this->roleCodes($user)]);

        return $this->json($this->output($user));
    }

    #[Route('/{id}/password', name: 'admin_user_password', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    public function password(#[CurrentUser] User $actor, User $user, #[MapRequestPayload] PasswordInput $input): Response
    {
        if (!$this->policy->canManageUser($actor, $user)) {
            return $this->forbidden('Seul un administrateur peut modifier un administrateur.');
        }
        $user->setPassword($this->hasher->hashPassword($user, $input->password));
        $this->em->flush();
        $this->audit->info('Mot de passe redéfini par un gestionnaire.', ['user' => (string) $user->getId(), 'by' => (string) $actor->getId()]);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}', name: 'admin_user_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    public function delete(#[CurrentUser] User $actor, User $user): Response
    {
        if ($user->getId()->equals($actor->getId())) {
            return $this->error('Vous ne pouvez pas supprimer votre propre compte.', Response::HTTP_CONFLICT);
        }
        if (!$this->policy->canManageUser($actor, $user)) {
            return $this->forbidden('Seul un administrateur peut supprimer un administrateur.');
        }
        if ($user->isEnabled() && \in_array('ROLE_ADMIN', $user->getRoles(), true) && $this->users->countActiveAdministrators() <= 1) {
            return $this->error('Il doit rester au moins un administrateur actif.', Response::HTTP_CONFLICT);
        }
        $this->audit->info('Compte supprimé.', ['user' => (string) $user->getId(), 'by' => (string) $actor->getId()]);
        $this->em->remove($user);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * Rôles demandés, si l'acteur peut tous les attribuer. Un rôle déjà détenu par la cible reste
     * autorisé (un gestionnaire peut modifier un compte sans pouvoir accorder ce rôle lui-même).
     *
     * @param list<string> $ids
     *
     * @return list<Role>|null
     */
    private function assignableRoles(User $actor, array $ids, ?User $target = null): ?array
    {
        $roles = $this->roles->findByIds(array_values(array_unique($ids)));
        if (\count($roles) !== \count(array_unique($ids))) {
            return null;
        }
        $kept = null === $target ? [] : array_map(static fn (Role $r): string => (string) $r->getId(), $target->getAccessRoles());
        foreach ($roles as $role) {
            if (!\in_array((string) $role->getId(), $kept, true) && !$this->policy->canAssign($actor, $role)) {
                return null;
            }
        }

        return $roles;
    }

    /** @return list<string> */
    private function roleCodes(User $user): array
    {
        return $this->codesOf($user->getAccessRoles());
    }

    /**
     * @param list<Role> $roles
     *
     * @return list<string>
     */
    private function codesOf(array $roles): array
    {
        $codes = array_map(static fn (Role $r): string => $r->getCode(), $roles);
        sort($codes);

        return $codes;
    }

    private function forbidden(string $message): JsonResponse
    {
        return $this->error($message, Response::HTTP_FORBIDDEN);
    }

    /** @return array<string, mixed> */
    private function output(User $user): array
    {
        return [
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'displayName' => $user->getDisplayName(),
            'enabled' => $user->isEnabled(),
            'admin' => \in_array('ROLE_ADMIN', $user->getRoles(), true),
            'roles' => array_map(fn (Role $r): array => ['id' => (string) $r->getId(), 'name' => $r->isSystem() ? $this->trans($r->getName(), [], $r->getSource()) : $r->getName()], $user->getAccessRoles()),
            'createdAt' => $user->getCreatedAt()->format(\DATE_ATOM),
            'lastLoginAt' => $user->getLastLoginAt()?->format(\DATE_ATOM),
        ];
    }
}
