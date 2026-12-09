<?php

declare(strict_types=1);

namespace App\Plugin\Sdk;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Classe de base du bundle d'un plugin (`backend.bundle` dans plugin.json).
 *
 * Par défaut, toutes les classes de backend/src sont des services autowirés et autoconfigurés
 * (contrôleurs, Voters, commandes, handlers Messenger…), sauf les entités. Un plugin peut
 * surcharger loadExtension() pour aller plus loin.
 *
 * Disposition attendue du paquet :
 *   backend/src/{Bundle}.php, backend/src/Controller/, backend/src/Entity/, backend/migrations/
 */
abstract class AbstractPlugin extends AbstractBundle
{
    public function getPath(): string
    {
        // backend/src/{Bundle}.php → backend/
        return \dirname((string) (new \ReflectionClass($this))->getFileName(), 2);
    }

    /** @param array<mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $src = $this->getPath().'/src';

        $container->services()
            ->defaults()->autowire()->autoconfigure()
            ->load($this->getNamespace().'\\', $src.'/')
            ->exclude([$src.'/Entity/', (string) (new \ReflectionClass($this))->getFileName()]);
    }
}
