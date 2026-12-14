<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\InstalledPlugin;
use App\I18n\Translator;
use Composer\Semver\Semver;

final readonly class InstalledPluginOutput
{
    public function __construct(
        public string $id,
        public string $name,
        public string $vendor,
        public string $version,
        public string $description,
        public bool $enabled,
        public bool $hasFrontend,
        public string $type,
        public \DateTimeImmutable $installedAt,
        public \DateTimeImmutable $updatedAt,
        /** Retrait signalé par le market (plugin ou version installée), sinon null. Le plugin reste actif. */
        public ?MarketWithdrawal $withdrawn = null,
        /** Le plugin déclare des réglages (Administration › Plugins › Réglages). */
        public bool $hasSettings = false,
        /** Tous les réglages obligatoires sont renseignés. */
        public bool $settingsComplete = true,
        /** @var list<array{id: string, name: string, constraint: string, installedVersion: ?string, satisfied: bool, optional: bool, active: bool}> plugins requis puis facultatifs */
        public array $dependencies = [],
        /** @var list<array{id: string, name: string, enabled: bool}> plugins installés qui requièrent celui-ci */
        public array $dependents = [],
    ) {
    }

    /**
     * @param array{disabled: bool, reason: string, disabledReleases: array<string, string>}|null $marketStatus
     * @param array<string, InstalledPlugin>                                                      $all          plugins installés, par identifiant
     */
    public static function fromEntity(InstalledPlugin $plugin, ?Translator $translator = null, ?array $marketStatus = null, bool $settingsComplete = true, array $all = []): self
    {
        $domain = $plugin->getPluginId();
        $name = static fn (InstalledPlugin $p): string => $translator?->trans($p->getName(), [], $p->getPluginId()) ?? $p->getName();

        $dependencies = [];
        foreach ($plugin->getDependencies() as $id => $constraint) {
            $dependency = $all[$id] ?? null;
            $dependencies[] = [
                'id' => $id,
                'name' => null === $dependency ? $id : $name($dependency),
                'constraint' => $constraint,
                'installedVersion' => $dependency?->getVersion(),
                'satisfied' => null !== $dependency && $dependency->isEnabled() && Semver::satisfies($dependency->getVersion(), $constraint),
                'optional' => false,
                'active' => true,
            ];
        }
        // Facultatifs (ADR 0012) : absents ou désactivés, ils ne posent pas de problème ; activés, ils doivent être compatibles.
        foreach ($plugin->getOptionalDependencies() as $id => $constraint) {
            $dependency = $all[$id] ?? null;
            $enabled = null !== $dependency && $dependency->isEnabled();
            $compatible = null !== $dependency && Semver::satisfies($dependency->getVersion(), $constraint);
            $dependencies[] = [
                'id' => $id,
                'name' => null === $dependency ? $id : $name($dependency),
                'constraint' => $constraint,
                'installedVersion' => $dependency?->getVersion(),
                'satisfied' => !$enabled || $compatible,
                'optional' => true,
                'active' => $enabled && $compatible,
            ];
        }
        $dependents = [];
        foreach ($all as $other) {
            if (isset($other->getDependencies()[$domain])) {
                $dependents[] = ['id' => $other->getPluginId(), 'name' => $name($other), 'enabled' => $other->isEnabled()];
            }
        }

        return new self(
            $plugin->getPluginId(),
            $translator?->trans($plugin->getName(), [], $domain) ?? $plugin->getName(),
            $plugin->getVendor(),
            $plugin->getVersion(),
            $translator?->trans($plugin->getDescription(), [], $domain) ?? $plugin->getDescription(),
            $plugin->isEnabled(),
            null !== $plugin->getFrontend(),
            $plugin->getType()->value,
            $plugin->getInstalledAt(),
            $plugin->getUpdatedAt(),
            MarketWithdrawal::of($marketStatus, $plugin->getVersion()),
            [] !== $plugin->getSettingDefinitions(),
            $settingsComplete,
            $dependencies,
            $dependents,
        );
    }
}
