<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MenuItem;
use App\Entity\MenuPosition;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<MenuItem> */
final class MenuItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MenuItem::class);
    }

    /** @return list<MenuItem> */
    public function findAllOrdered(): array
    {
        /* @var list<MenuItem> */
        return $this->findBy([], ['position' => 'ASC', 'sortOrder' => 'ASC'], 500);
    }

    /** @return list<MenuItem> */
    public function findBySource(string $source): array
    {
        /* @var list<MenuItem> */
        return $this->findBy(['source' => $source]);
    }

    public function nextOrder(MenuPosition $position): int
    {
        return 1 + (int) $this->createQueryBuilder('m')
            ->select('MAX(m.sortOrder)')
            ->where('m.position = :position')
            ->setParameter('position', $position)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
