<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Role;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Role> */
final class RoleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Role::class);
    }

    public function findOneByCode(string $code): ?Role
    {
        return $this->findOneBy(['code' => $code]);
    }

    /** @return list<Role> */
    public function findBySource(string $source): array
    {
        /* @var list<Role> */
        return $this->findBy(['source' => $source]);
    }

    /** @return list<Role> */
    public function findAllOrdered(): array
    {
        /* @var list<Role> */
        return $this->findBy([], ['system' => 'DESC', 'name' => 'ASC'], 200);
    }

    /**
     * @param list<string> $ids
     *
     * @return list<Role>
     */
    public function findByIds(array $ids): array
    {
        /* @var list<Role> */
        return [] === $ids ? [] : $this->findBy(['id' => $ids]);
    }
}
