<?php

declare(strict_types=1);

namespace App\Access;

use App\Entity\User;
use App\Repository\PermissionRepository;
use Symfony\Contracts\Service\ResetInterface;

/** Droits effectifs d'un utilisateur (une requête par utilisateur et par requête HTTP). */
final class PermissionResolver implements ResetInterface
{
    /** @var array<string, array{all: bool, codes: array<string, true>}> */
    private array $cache = [];

    public function __construct(
        private readonly PermissionRepository $permissions,
    ) {
    }

    public function isGranted(User $user, string $code): bool
    {
        if (!$user->isEnabled()) {
            return false;
        }
        $resolved = $this->resolve($user);

        return $resolved['all'] || isset($resolved['codes'][$code]);
    }

    public function hasAll(User $user): bool
    {
        return $user->isEnabled() && $this->resolve($user)['all'];
    }

    /** @return list<string> codes accordés (tous les droits existants pour un administrateur) */
    public function codes(User $user): array
    {
        if (!$user->isEnabled()) {
            return [];
        }
        if ($this->resolve($user)['all']) {
            return array_map(static fn ($p): string => $p->getCode(), $this->permissions->findAllOrdered());
        }

        return array_keys($this->resolve($user)['codes']);
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    /** @return array{all: bool, codes: array<string, true>} */
    private function resolve(User $user): array
    {
        $key = (string) $user->getId();
        if (!isset($this->cache[$key])) {
            $all = \in_array('ROLE_ADMIN', $user->getRoles(), true);
            $this->cache[$key] = [
                'all' => $all,
                'codes' => $all ? [] : array_fill_keys($this->permissions->codesGrantedTo($user), true),
            ];
        }

        return $this->cache[$key];
    }
}
