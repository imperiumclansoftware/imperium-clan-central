<?php

declare(strict_types=1);

namespace App\Plugin\Registry;

use App\Plugin\InvalidPluginException;
use App\Plugin\Manifest\PluginManifest;

/** Plugin activé, tel que lu par le Kernel au démarrage (avant tout accès à la base). */
final readonly class RegistryEntry
{
    public function __construct(
        public string $id,
        public string $version,
        public string $coreConstraint,
        public ?string $namespace,
        public ?string $bundle,
        /** @var array<string, string> plugins requis : identifiant → contrainte de version */
        public array $dependencies = [],
        /** @var array<string, string> plugins facultatifs : chargés avant celui-ci s'ils sont actifs (cœur ≥ 0.1.8) */
        public array $optionalDependencies = [],
    ) {
    }

    public static function fromManifest(PluginManifest $manifest): self
    {
        return new self($manifest->id, $manifest->version, $manifest->coreConstraint, $manifest->backendNamespace, $manifest->backendBundle, $manifest->dependencies, $manifest->optionalDependencies);
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $id = $data['id'] ?? null;
        $version = $data['version'] ?? null;
        $core = $data['core'] ?? null;
        $namespace = $data['namespace'] ?? null;
        $bundle = $data['bundle'] ?? null;
        $dependencies = $data['dependencies'] ?? []; // absent des registres écrits avant le cœur 0.1.3
        $optional = $data['optionalDependencies'] ?? []; // cœur 0.1.8

        if (!\is_string($id) || 1 !== preg_match(PluginManifest::ID_PATTERN, $id)
            || !\is_string($version) || 1 !== preg_match(PluginManifest::VERSION_PATTERN, $version)
            || !\is_string($core)
            || (null !== $namespace && !\is_string($namespace)) || (null !== $bundle && !\is_string($bundle))
            || ((null === $namespace) !== (null === $bundle)) || !\is_array($dependencies) || !\is_array($optional)) {
            throw new InvalidPluginException('Entrée de registre invalide.');
        }

        // Le registre n'est écrit que par l'installateur ; on revalide quand même ce qui touche au chargement de code.
        if (null !== $namespace && null !== $bundle) {
            PluginManifest::fromArray([
                'schema' => PluginManifest::SCHEMA, 'id' => $id, 'name' => $id, 'version' => $version, 'vendor' => '-', 'core' => $core,
                'backend' => ['namespace' => $namespace, 'bundle' => $bundle],
            ]);
        }
        $dependencies = PluginManifest::parseDependencies($dependencies, $id);
        $optional = PluginManifest::parseOptionalDependencies($optional, $id, $dependencies);

        return new self($id, $version, $core, $namespace, $bundle, $dependencies, $optional);
    }

    /** @return array{id: string, version: string, core: string, namespace: ?string, bundle: ?string, dependencies?: array<string, string>, optionalDependencies?: array<string, string>} */
    public function toArray(): array
    {
        $data = ['id' => $this->id, 'version' => $this->version, 'core' => $this->coreConstraint, 'namespace' => $this->namespace, 'bundle' => $this->bundle];
        // Clé omise sans dépendance : empreinte (répertoire de cache) inchangée pour les registres existants.
        if ([] !== $this->dependencies) {
            $data['dependencies'] = $this->dependencies;
        }
        if ([] !== $this->optionalDependencies) {
            $data['optionalDependencies'] = $this->optionalDependencies;
        }

        return $data;
    }

    public function slug(): string
    {
        return PluginManifest::slug($this->id);
    }
}
