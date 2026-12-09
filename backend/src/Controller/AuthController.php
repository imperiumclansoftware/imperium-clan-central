<?php

declare(strict_types=1);

namespace App\Controller;

use App\Access\PermissionResolver;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AuthController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly PermissionResolver $permissions,
    ) {
    }

    /** Le firewall json_login authentifie avant d'arriver ici ; un échec renvoie un 401 générique. */
    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    public function login(#[CurrentUser] ?User $user): JsonResponse
    {
        if (null === $user) {
            return $this->error('Identifiants invalides.', 401);
        }

        return $this->me($user);
    }

    /**
     * État de la session, public : 200 avec `user: null` hors connexion, pour que l'interface
     * vérifie la session au démarrage sans provoquer de 401. N'expose que l'utilisateur courant.
     */
    #[Route('/api/session', name: 'api_session', methods: ['GET'])]
    public function session(#[CurrentUser] ?User $user): JsonResponse
    {
        return $this->json(['user' => null === $user ? null : $this->describe($user)]);
    }

    #[Route('/api/me', name: 'api_me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->describe($user));
    }

    #[Route('/api/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par le firewall.');
    }

    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        return $this->json(['status' => 'ok']);
    }

    /**
     * Les droits servent à l'ergonomie de l'interface (masquer un menu) ; chaque API les revérifie.
     *
     * @return array<string, mixed>
     */
    private function describe(User $user): array
    {
        return [
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'displayName' => $user->getDisplayName(),
            'roles' => array_map(fn ($r): string => $r->isSystem() ? $this->trans($r->getName(), [], $r->getSource()) : $r->getName(), $user->getAccessRoles()),
            'admin' => $this->permissions->hasAll($user),
            'permissions' => $this->permissions->codes($user),
            'theme' => $user->getTheme(),
            'locale' => $user->getLocale(),
        ];
    }
}
