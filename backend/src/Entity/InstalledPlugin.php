<?php

declare(strict_types=1);

namespace App\Entity;

use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Manifest\PluginMenuItem;
use App\Plugin\Manifest\PluginSetting;
use App\Plugin\Manifest\PluginType;
use App\Plugin\Manifest\PluginWidget;
use App\Repository\InstalledPluginRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Plugin présent sur cette instance. Mis à jour par le worker APRÈS la bascule du registre :
 * `enabled` reflète donc ce que le Kernel charge réellement.
 */
#[ORM\Entity(repositoryClass: InstalledPluginRepository::class)]
class InstalledPlugin
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 64, unique: true)]
    private string $pluginId;

    #[ORM\Column(length: 32)]
    private string $version;

    #[ORM\Column(length: 80)]
    private string $name;

    #[ORM\Column(length: 80)]
    private string $vendor;

    #[ORM\Column(type: Types::TEXT)]
    private string $description;

    #[ORM\Column]
    private bool $enabled = true;

    #[ORM\Column(length: 16, enumType: PluginType::class, options: ['default' => 'feature'])]
    private PluginType $type = PluginType::Feature;

    /** @var array{remoteEntry: string, exposedModule: string|null, menu: list<array{label: string, path: string, icon?: string|null, permission?: string|null}>, widgetsModule?: string|null, widgets?: list<array<string, mixed>>}|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $frontend = null;

    /** @var list<array<string, mixed>>|null réglages déclarés par la version installée (PluginSetting::toArray) */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $settings = null;

    /** @var array<string, string>|null plugins requis par la version installée : identifiant → contrainte */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $dependencies = null;

    /** @var array<string, string>|null plugins facultatifs de la version installée : identifiant → contrainte (ADR 0012) */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $optionalDependencies = null;

    #[ORM\Column]
    private \DateTimeImmutable $installedAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(PluginManifest $manifest)
    {
        $this->id = Uuid::v7();
        $this->pluginId = $manifest->id;
        $this->installedAt = new \DateTimeImmutable();
        $this->applyManifest($manifest);
    }

    public function applyManifest(PluginManifest $manifest): void
    {
        \assert($manifest->id === $this->pluginId);
        $this->version = $manifest->version;
        $this->name = $manifest->name;
        $this->vendor = $manifest->vendor;
        $this->description = $manifest->description;
        $this->type = $manifest->type;
        $this->frontend = null === $manifest->frontendRemoteEntry ? null : [
            'remoteEntry' => $manifest->frontendRemoteEntry,
            'exposedModule' => $manifest->frontendExposedModule,
            'menu' => array_map(static fn (PluginMenuItem $m): array => [
                'label' => $m->label,
                'path' => $m->path,
                'icon' => $m->icon,
                // code complet, tel que vérifié par #[IsGranted] et par l'interface
                'permission' => null === $m->permission ? null : $manifest->permissionCode($m->permission),
            ], $manifest->menu),
            'widgetsModule' => $manifest->frontendWidgetsModule,
            'widgets' => array_map(static fn (PluginWidget $w): array => $w->toArray(null === $w->permission ? null : $manifest->permissionCode($w->permission)), $manifest->widgets),
        ];
        $this->settings = array_map(static fn (PluginSetting $s): array => $s->toArray(), $manifest->settings);
        $this->dependencies = $manifest->dependencies;
        $this->optionalDependencies = $manifest->optionalDependencies;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @return list<PluginSetting> réglages déclarés (revalidés à la lecture) */
    public function getSettingDefinitions(): array
    {
        return array_map(static fn (array $s): PluginSetting => PluginSetting::fromArray($s), $this->settings ?? []);
    }

    /** @return array<string, string> plugins requis : identifiant → contrainte de version */
    public function getDependencies(): array
    {
        return $this->dependencies ?? [];
    }

    /** @return array<string, string> plugins facultatifs : identifiant → contrainte de version */
    public function getOptionalDependencies(): array
    {
        return $this->optionalDependencies ?? [];
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPluginId(): string
    {
        return $this->pluginId;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getVendor(): string
    {
        return $this->vendor;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getType(): PluginType
    {
        return $this->type;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @return array{remoteEntry: string, exposedModule: string|null, menu: list<array{label: string, path: string, icon?: string|null, permission?: string|null}>, widgetsModule?: string|null, widgets?: list<array<string, mixed>>}|null */
    public function getFrontend(): ?array
    {
        return $this->frontend;
    }

    public function getInstalledAt(): \DateTimeImmutable
    {
        return $this->installedAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
