<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InstalledPlugin;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<InstalledPlugin> */
final class InstalledPluginRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InstalledPlugin::class);
    }

    public function findOneByPluginId(string $pluginId): ?InstalledPlugin
    {
        return $this->findOneBy(['pluginId' => $pluginId]);
    }

    /** @return list<InstalledPlugin> */
    public function findAllOrdered(): array
    {
        /* @var list<InstalledPlugin> */
        return $this->findBy([], ['name' => 'ASC'], 500);
    }

    /** @return list<InstalledPlugin> */
    public function findEnabled(): array
    {
        /* @var list<InstalledPlugin> */
        return $this->findBy(['enabled' => true], ['name' => 'ASC'], 500);
    }
}
