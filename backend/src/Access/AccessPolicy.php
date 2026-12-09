<?php

declare(strict_types=1);

namespace App\Access;

use App\Entity\Role;
use App\Entity\User;

/**
 * Règles anti-élévation de privilèges pour la gestion des comptes et des rôles :
 * - seul un administrateur (tous les droits) peut gérer un administrateur ou attribuer un rôle « tous les droits » ;
 * - un gestionnaire ne peut attribuer qu'un rôle dont il détient lui-même tous les droits,
 *   et ne peut composer un rôle qu'avec des droits qu'il détient.
 */
final readonly class AccessPolicy
{
    public function __construct(
        private PermissionResolver $resolver,
    ) {
    }

    public function canManageUser(User $actor, User $target): bool
    {
        return $this->resolver->hasAll($actor) || !\in_array('ROLE_ADMIN', $target->getRoles(), true);
    }

    public function canAssign(User $actor, Role $role): bool
    {
        if ($this->resolver->hasAll($actor)) {
            return true;
        }
        if ($role->hasAllPermissions()) {
            return false;
        }
        $granted = array_flip($this->resolver->codes($actor));
        foreach ($role->getPermissions() as $permission) {
            if (!isset($granted[$permission->getCode()])) {
                return false;
            }
        }

        return true;
    }

    /** @param list<string> $codes */
    public function canGrantPermissions(User $actor, array $codes): bool
    {
        return $this->resolver->hasAll($actor) || [] === array_diff($codes, $this->resolver->codes($actor));
    }
}
