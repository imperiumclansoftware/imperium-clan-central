<?php

declare(strict_types=1);

namespace App\Security;

use App\Access\PermissionResolver;
use App\Entity\Permission;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits nommés : #[IsGranted('core.users.manage')] ou, dans un plugin, #[IsGranted('imperium.hello.greetings.create')].
 * Ne traite que les attributs au format d'un code de droit (minuscules, au moins un point) : ROLE_* et
 * IS_AUTHENTICATED_* restent gérés par Symfony. Les Voters de ressource (propriétaire…) restent nécessaires.
 *
 * @extends Voter<string, mixed>
 */
final class PermissionVoter extends Voter
{
    public function __construct(
        private readonly PermissionResolver $resolver,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return 1 === preg_match(Permission::CODE_PATTERN, $attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $this->resolver->isGranted($user, $attribute);
    }
}
