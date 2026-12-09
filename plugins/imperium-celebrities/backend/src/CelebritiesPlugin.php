<?php

declare(strict_types=1);

namespace Plugin\Imperium\Celebrities;

use App\Plugin\Sdk\AbstractPlugin;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * Plugin de fonctionnalité « Célébrités ». Dépend du plugin de service imperium.tmdb (^1.2, déclaré dans
 * plugin.json) : son service Plugin\Imperium\Tmdb\Service\Tmdb est injecté dans CelebrityCatalog. Le cœur
 * n'active ce plugin que lorsque TMDB est installé, activé et compatible.
 */
final class CelebritiesPlugin extends AbstractPlugin
{
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('framework', [
            'rate_limiter' => [
                'imperium_celebrities_user' => ['policy' => 'sliding_window', 'limit' => 120, 'interval' => '1 minute'],
            ],
        ]);
    }
}
