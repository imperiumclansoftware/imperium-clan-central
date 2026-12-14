<?php

declare(strict_types=1);

namespace App\Plugin\Registry;

use App\Plugin\InvalidPluginException;
use Composer\Semver\Semver;

/**
 * Liste des plugins ACTIVÉS (`registry.json` dans le volume des plugins).
 *
 * Lue par le Kernel à chaque démarrage, avant le conteneur : elle décide quels bundles, routes,
 * mappings Doctrine et migrations sont chargés. Le répertoire de cache dépend de son empreinte,
 * si bien qu'un changement de registre bascule atomiquement vers un conteneur déjà préchauffé.
 *
 * Elle n'est écrite que par le worker d'installation (PluginLifecycle). Voir ADR 0003.
 */
final class PluginRegistry
{
    public const string FILE = 'registry.json';
    public const string CANDIDATE_FILE = 'registry.next.json';

    /** @var array<string, true> */
    private static array $autoloaded = [];

    /** @param list<RegistryEntry> $entries */
    private function __construct(
        private readonly string $pluginsDir,
        private readonly array $entries,
    ) {
    }

    /**
     * Construit le registre à partir des variables d'environnement :
     * - ICC_PLUGINS_DIR : volume des plugins (relatif au projet ou absolu), `var/plugins` par défaut ;
     * - ICC_SAFE_MODE=1 : démarre sans aucun plugin (récupération après un plugin défaillant) ;
     * - ICC_PLUGIN_REGISTRY=registry.next.json : registre candidat, utilisé uniquement par les
     *   sous-processus de l'installateur pour préchauffer le cache et migrer avant la bascule.
     */
    public static function fromEnvironment(string $projectDir): self
    {
        $dir = self::env('ICC_PLUGINS_DIR') ?? 'var/plugins';
        $dir = str_starts_with($dir, '/') ? $dir : $projectDir.'/'.$dir;

        if (\in_array(self::env('ICC_SAFE_MODE'), ['1', 'true'], true)) {
            return new self($dir, []);
        }

        $file = self::CANDIDATE_FILE === self::env('ICC_PLUGIN_REGISTRY') ? self::CANDIDATE_FILE : self::FILE;

        try {
            return self::load($dir, $file);
        } catch (InvalidPluginException $e) {
            // Un registre illisible ne doit pas rendre toute l'application indisponible : on démarre sans plugin.
            error_log('Imperium Clan Central : registre des plugins ignoré ('.$e->getMessage().').');

            return new self($dir, []);
        }
    }

    public static function load(string $pluginsDir, string $file = self::FILE): self
    {
        $path = $pluginsDir.'/'.$file;
        if (!is_file($path)) {
            return new self($pluginsDir, []);
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidPluginException('Registre des plugins illisible.');
        }
        if (!\is_array($data) || 1 !== ($data['schema'] ?? null) || !\is_array($data['plugins'] ?? null)) {
            throw new InvalidPluginException('Registre des plugins invalide.');
        }

        $entries = [];
        foreach ($data['plugins'] as $item) {
            $entry = RegistryEntry::fromArray(\is_array($item) ? $item : []);
            $entries[$entry->id] = $entry;
        }

        return new self($pluginsDir, array_values($entries));
    }

    /** @param list<RegistryEntry> $entries */
    public static function write(string $pluginsDir, array $entries, string $file = self::FILE): void
    {
        usort($entries, static fn (RegistryEntry $a, RegistryEntry $b): int => $a->id <=> $b->id);
        $json = json_encode(['schema' => 1, 'plugins' => array_map(static fn (RegistryEntry $e): array => $e->toArray(), $entries)], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES);

        // Écriture atomique : fichier temporaire puis rename() dans le même répertoire.
        $tmp = $pluginsDir.'/.'.$file.'.'.bin2hex(random_bytes(6));
        if (false === file_put_contents($tmp, $json."\n", \LOCK_EX) || !rename($tmp, $pluginsDir.'/'.$file)) {
            @unlink($tmp);
            throw new \RuntimeException('Écriture du registre des plugins impossible.');
        }
    }

    public function pluginsDir(): string
    {
        return $this->pluginsDir;
    }

    /** @return list<RegistryEntry> tous les plugins activés, compatibles ou non */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * Plugins activés, présents sur disque, compatibles avec cette version du cœur et dont chaque dépendance est
     * elle-même chargée dans une version compatible ; triés pour que les dépendances précèdent les plugins qui en ont
     * besoin (ordre des bundles). Un plugin dont une dépendance manque n'est pas chargé : il ne casse pas le conteneur.
     * Dépendance facultative (ADR 0012) : absente, elle est ignorée ; chargée, elle passe avant et doit être compatible.
     *
     * @return list<RegistryEntry>
     */
    public function active(string $coreVersion): array
    {
        $candidates = [];
        foreach ($this->entries as $entry) {
            if (is_dir($this->pathOf($entry)) && Semver::satisfies($coreVersion, $entry->coreConstraint)) {
                $candidates[$entry->id] = $entry;
            }
        }

        $ordered = [];
        // Premier passage : on attend aussi les dépendances facultatives encore candidates. Si plus rien n'avance
        // (cycle par des dépendances facultatives), second passage qui ne les attend plus.
        foreach ([true, false] as $waitForOptional) {
            do {
                $progress = false;
                foreach ($candidates as $id => $entry) {
                    if (!self::ready($entry, $ordered, $waitForOptional ? $candidates : [])) {
                        continue;
                    }
                    $ordered[$id] = $entry;
                    unset($candidates[$id]);
                    $progress = true;
                }
            } while ($progress && [] !== $candidates);
        }

        // Restent : dépendance absente ou cycle. Puis éviction en cascade des versions incompatibles.
        do {
            $evicted = false;
            foreach ($ordered as $id => $entry) {
                foreach ($entry->dependencies as $dependency => $constraint) {
                    if (!isset($ordered[$dependency]) || !Semver::satisfies($ordered[$dependency]->version, $constraint)) {
                        unset($ordered[$id]);
                        $evicted = true;
                        continue 2;
                    }
                }
                foreach ($entry->optionalDependencies as $dependency => $constraint) {
                    if (isset($ordered[$dependency]) && !Semver::satisfies($ordered[$dependency]->version, $constraint)) {
                        unset($ordered[$id]);
                        $evicted = true;
                        continue 2;
                    }
                }
            }
        } while ($evicted);

        return array_values($ordered);
    }

    /**
     * @param array<string, RegistryEntry> $ordered déjà chargés
     * @param array<string, RegistryEntry> $pending dépendances facultatives à attendre
     */
    private static function ready(RegistryEntry $entry, array $ordered, array $pending): bool
    {
        foreach ($entry->dependencies as $dependency => $constraint) {
            if (!isset($ordered[$dependency])) {
                return false;
            }
        }
        foreach ($entry->optionalDependencies as $dependency => $constraint) {
            if (isset($pending[$dependency])) {
                return false;
            }
        }

        return true;
    }

    public function pathOf(RegistryEntry $entry): string
    {
        return $this->pluginsDir.'/'.$entry->id.'/'.$entry->version;
    }

    /** Empreinte non cryptographique (xxh128) du jeu de plugins actifs : suffixe du répertoire de cache. */
    public function fingerprint(string $coreVersion): string
    {
        $active = $this->active($coreVersion);
        if ([] === $active) {
            return 'core';
        }

        return 'p'.substr(hash('xxh128', json_encode(array_map(static fn (RegistryEntry $e): array => $e->toArray(), $active), \JSON_THROW_ON_ERROR)), 0, 16);
    }

    /** Autoloader PSR-4 : Plugin\Editeur\Nom\ → {plugins}/{id}/{version}/backend/src/. */
    public function registerAutoloader(string $coreVersion): void
    {
        foreach ($this->active($coreVersion) as $entry) {
            if (null === $entry->namespace || isset(self::$autoloaded[$entry->namespace])) {
                continue;
            }
            self::$autoloaded[$entry->namespace] = true;
            $prefix = $entry->namespace;
            $base = $this->pathOf($entry).'/backend/src/';

            spl_autoload_register(static function (string $class) use ($prefix, $base): void {
                if (!str_starts_with($class, $prefix)) {
                    return;
                }
                $relative = substr($class, \strlen($prefix));
                if (1 !== preg_match('/^[A-Za-z0-9_\\\\]+$/', $relative)) {
                    return;
                }
                $file = $base.str_replace('\\', '/', $relative).'.php';
                if (is_file($file)) {
                    require $file;
                }
            });
        }
    }

    private static function env(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? null;

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
