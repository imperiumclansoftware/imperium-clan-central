<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Plugin\CoreVersion;
use App\Plugin\Lifecycle\RegistryApplier;
use App\Plugin\Registry\PluginRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

/**
 * Après une bascule du registre, le worker s'arrête proprement : il a chargé l'ancien conteneur.
 * Le superviseur (restart: unless-stopped en Docker) le relance avec les plugins à jour.
 *
 * Le worker des plugins le sait aussitôt (c'est lui qui bascule) ; les autres workers (tâches de fond des
 * plugins, ADR 0011) relisent l'empreinte du registre toutes les quelques secondes, entre deux messages.
 */
final class PluginWorkerRestartSubscriber implements EventSubscriberInterface
{
    private const int CHECK_INTERVAL = 5;

    private int $lastCheck = 0;

    public function __construct(
        private readonly RegistryApplier $applier,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        // Le répertoire de cache du conteneur chargé se termine par l'empreinte de son registre (Kernel::getCacheDir()).
        #[Autowire('%kernel.cache_dir%')] private readonly string $cacheDir,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [WorkerRunningEvent::class => 'onWorkerRunning'];
    }

    public function onWorkerRunning(WorkerRunningEvent $event): void
    {
        if ($this->applier->isRestartRequired() || $this->registryChanged()) {
            $event->getWorker()->stop();
        }
    }

    private function registryChanged(): bool
    {
        $now = time();
        if ($now - $this->lastCheck < self::CHECK_INTERVAL) {
            return false;
        }
        $this->lastCheck = $now;

        return PluginRegistry::fromEnvironment($this->projectDir)->fingerprint(CoreVersion::VERSION) !== basename($this->cacheDir);
    }
}
