<?php

declare(strict_types=1);

namespace App;

use App\Plugin\CoreVersion;
use App\Plugin\Registry\PluginRegistry;
use App\Plugin\Sdk\AbstractPlugin;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\BundleInterface; // type attendu par Kernel::registerBundles() en 8.1
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Kernel du cœur, étendu pour charger les plugins activés (voir ADR 0003) :
 * bundles, autoload PSR-4, routes préfixées /api/ext/{id}, entités et migrations.
 */
class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        registerBundles as private registerCoreBundles;
        configureContainer as private configureCoreContainer;
        configureRoutes as private configureCoreRoutes;
    }

    private ?PluginRegistry $plugins = null;

    public function getPluginRegistry(): PluginRegistry
    {
        return $this->plugins ??= PluginRegistry::fromEnvironment($this->getProjectDir());
    }

    public function registerBundles(): iterable
    {
        foreach ($this->registerCoreBundles() as $bundle) {
            if ($bundle instanceof BundleInterface) {
                yield $bundle;
            }
        }

        $registry = $this->getPluginRegistry();
        foreach ($registry->active(CoreVersion::VERSION) as $entry) {
            if (null === $entry->bundle) {
                continue;
            }
            $bundle = is_subclass_of($entry->bundle, AbstractPlugin::class) ? new ($entry->bundle)() : null;
            if (!$bundle instanceof AbstractPlugin) {
                throw new \LogicException(\sprintf('Le plugin %s doit fournir une classe %s.', $entry->id, AbstractPlugin::class));
            }
            yield $bundle;
        }
    }

    /**
     * L'autoloader des plugins doit exister avant l'instanciation des bundles, y compris quand
     * le Kernel les recrée depuis le cache ({Container}.bundles.php) sans appeler registerBundles().
     */
    protected function initializeBundles(): void
    {
        $this->getPluginRegistry()->registerAutoloader(CoreVersion::VERSION);
        parent::initializeBundles();
    }

    /** Un répertoire de cache par jeu de plugins actifs : la bascule après installation est atomique. */
    public function getCacheDir(): string
    {
        // APP_CACHE_DIR (Docker : /data/cache, volume partagé par le serveur web et le worker qui préchauffe).
        $dir = $_SERVER['APP_CACHE_DIR'] ?? null;
        $base = \is_string($dir) && '' !== $dir
            ? (str_starts_with($dir, '/') ? $dir : $this->getProjectDir().'/'.$dir).'/'.$this->environment
            : parent::getCacheDir();

        return $base.'/'.$this->getPluginRegistry()->fingerprint(CoreVersion::VERSION);
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $this->configureCoreContainer($container);

        $registry = $this->getPluginRegistry();
        $container->parameters()->set('app.plugins_dir', $registry->pluginsDir());
        $active = [];
        foreach ($registry->active(CoreVersion::VERSION) as $entry) {
            $active[$entry->id] = $entry->version;
        }
        $container->parameters()->set('app.plugins.active', $active);

        $mappings = [];
        $migrations = [];
        foreach ($registry->active(CoreVersion::VERSION) as $entry) {
            if (null === $entry->namespace) {
                continue;
            }
            $path = $registry->pathOf($entry).'/backend';
            if (is_dir($path.'/src/Entity')) {
                $mappings['Plugin_'.$entry->slug()] = [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => $path.'/src/Entity',
                    'prefix' => $entry->namespace.'Entity',
                ];
            }
            if (is_dir($path.'/migrations')) {
                $migrations[$entry->namespace.'Migrations'] = $path.'/migrations';
            }
        }

        if ([] !== $mappings) {
            $container->extension('doctrine', ['orm' => ['mappings' => $mappings]]);
        }
        if ([] !== $migrations) {
            $container->extension('doctrine_migrations', ['migrations_paths' => $migrations]);
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $this->configureCoreRoutes($routes);

        // Les routes d'un plugin sont confinées sous /api/ext/{id} : elles héritent du refus par défaut
        // d'access_control (authentification complète) et ne peuvent pas masquer une route du cœur.
        $registry = $this->getPluginRegistry();
        foreach ($registry->active(CoreVersion::VERSION) as $entry) {
            $controllers = $registry->pathOf($entry).'/backend/src/Controller';
            if (null !== $entry->namespace && is_dir($controllers)) {
                $routes->import($controllers, 'attribute')
                    ->prefix('/api/ext/'.$entry->id)
                    ->namePrefix('plugin_'.$entry->slug().'_');
            }
        }
    }
}
