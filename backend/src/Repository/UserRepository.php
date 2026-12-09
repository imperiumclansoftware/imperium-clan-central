<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Role;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/** @extends ServiceEntityRepository<User> */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public const int MAX_PAGE_SIZE = 100;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** Rehachage transparent à la connexion quand les paramètres Argon2id évoluent. */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }

    /** @return array{items: list<User>, total: int} */
    public function search(string $query, int $page, int $size): array
    {
        $size = max(1, min($size, self::MAX_PAGE_SIZE));
        $page = max(1, min($page, 10000));
        $qb = $this->createQueryBuilder('u');
        $query = trim(mb_substr($query, 0, 100));
        if ('' !== $query) {
            $qb->where('LOWER(u.email) LIKE :q OR LOWER(u.displayName) LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_strtolower($query), '%_\\').'%');
        }
        $total = (int) (clone $qb)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
        /** @var list<User> $items */
        $items = $qb->orderBy('u.email', 'ASC')->setFirstResult(($page - 1) * $size)->setMaxResults($size)->getQuery()->getResult();

        return ['items' => $items, 'total' => $total];
    }

    /** Nombre de comptes actifs ayant un rôle « tous les droits » (pour ne jamais perdre le dernier administrateur). */
    public function countActiveAdministrators(): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(DISTINCT u.id)')
            ->join('u.accessRoles', 'r')
            ->where('u.enabled = true')
            ->andWhere('r.allPermissions = true')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countWithRole(Role $role): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->join('u.accessRoles', 'r')
            ->where('r.id = :role')
            ->setParameter('role', $role->getId(), UuidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
