<?php

declare(strict_types=1);

namespace App\Plugin\Sdk;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Plugins chargés par cette instance (cœur ≥ 0.1.8) : identifiant → version. Sert aux dépendances facultatives
 * (ADR 0012) : un plugin vérifie qu'un autre est actif avant d'utiliser ses services.
 *
 *   public function __construct(private ActivePlugins $plugins, private ?Immich $immich = null) {}
 *   if ($this->plugins->has('imperium.immich') && null !== $this->immich) { … }
 *
 * Ne jamais étendre ni implémenter une classe d'un plugin facultatif : absent, il casserait le chargement des services.
 */
final readonly class ActivePlugins
{
    /** @param array<string, string> $plugins */
    public function __construct(
        #[Autowire('%app.plugins.active%')] private array $plugins,
    ) {
    }

    public function has(string $pluginId): bool
    {
        return isset($this->plugins[$pluginId]);
    }

    public function version(string $pluginId): ?string
    {
        return $this->plugins[$pluginId] ?? null;
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return $this->plugins;
    }
}
