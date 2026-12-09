<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PluginOperation;
use App\Entity\PluginOperationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PluginOperation> */
final class PluginOperationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PluginOperation::class);
    }

    public function hasUnfinishedFor(string $pluginId): bool
    {
        return null !== $this->createQueryBuilder('o')
            ->select('o.id')
            ->where('o.pluginId = :pluginId')
            ->andWhere('o.status IN (:statuses)')
            ->setParameter('pluginId', $pluginId)
            ->setParameter('statuses', [PluginOperationStatus::Pending->value, PluginOperationStatus::Running->value])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<PluginOperation> */
    public function findRecent(int $limit): array
    {
        /* @var list<PluginOperation> */
        return $this->findBy([], ['createdAt' => 'DESC'], max(1, min($limit, 100)));
    }
}
