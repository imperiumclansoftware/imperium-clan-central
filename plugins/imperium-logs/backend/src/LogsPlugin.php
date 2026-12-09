<?php

declare(strict_types=1);

namespace Plugin\Imperium\Logs;

use App\Plugin\Sdk\AbstractPlugin;
use Plugin\Imperium\Logs\Logging\DatabaseLogHandler;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * Branche le gestionnaire de journaux en base sur Monolog tant que le plugin est actif.
 * Les canaux event et doctrine ne passent jamais par lui (bruit, et pas de journalisation de ses propres requêtes).
 */
final class LogsPlugin extends AbstractPlugin
{
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('monolog', [
            'handlers' => [
                'imperium_logs' => [
                    'type' => 'service',
                    'id' => DatabaseLogHandler::class,
                    'channels' => ['!event', '!doctrine'],
                ],
            ],
        ]);
    }
}
