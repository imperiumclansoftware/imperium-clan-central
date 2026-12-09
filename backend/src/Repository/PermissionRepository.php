<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Permission;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/** @extends ServiceEntityRepository<Permission> */
final class PermissionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Permission::class);
    }

    /** @return list<Permission> */
    public function findAllOrdered(): array
    {
        /* @var list<Permission> */
        return $this->findBy([], ['source' => 'ASC', 'code' => 'ASC']);
    }

    /** @return list<Permission> */
    public function findBySource(string $source): array
    {
        /* @var list<Permission> */
        return $this->findBy(['source' => $source]);
    }

    /**
     * @param list<string> $codes
     *
     * @return list<Permission>
     */
    public function findByCodes(array $codes): array
    {
        /* @var list<Permission> */
        return [] === $codes ? [] : $this->findBy(['code' => $codes]);
    }

    /** @return list<string> codes accordés à l'utilisateur par ses rôles (requête unique) */
    public function codesGrantedTo(User $user): array
    {
        $codes = $this->createQueryBuilder('p')
            ->select('DISTINCT p.code')
            ->join('App\Entity\Role', 'r', 'WITH', 'p MEMBER OF r.permissions')
            ->join('App\Entity\User', 'u', 'WITH', 'r MEMBER OF u.accessRoles')
            ->where('u = :user')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_filter($codes, \is_string(...)));
    }
}
