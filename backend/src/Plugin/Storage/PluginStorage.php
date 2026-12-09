<?php

declare(strict_types=1);

namespace App\Plugin\Storage;

use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Package\SafeZipExtractor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Répertoire de données persistant d'un plugin (cœur ≥ 0.1.4, ADR 0011), hors de public/ et hors du code installé :
 *   $dir = $storage->directory('imperium.downloader');   // {ICC_PLUGIN_DATA_DIR}/imperium.downloader, créé en 0750
 *
 * Partagé par le serveur web et les workers (Docker : volume /data). Supprimé à la désinstallation du plugin.
 */
final readonly class PluginStorage
{
    private string $baseDir;

    public function __construct(
        #[Autowire('%kernel.project_dir%')] string $projectDir,
        #[Autowire('%env(default::ICC_PLUGIN_DATA_DIR)%')] ?string $dataDir = null,
    ) {
        $dir = null === $dataDir || '' === $dataDir ? 'var/plugin-data' : $dataDir;
        $this->baseDir = str_starts_with($dir, '/') ? rtrim($dir, '/') : $projectDir.'/'.$dir;
    }

    public function directory(string $pluginId): string
    {
        $dir = $this->baseDir.'/'.self::checkedId($pluginId);
        if (!is_dir($dir) && !mkdir($dir, 0o750, true) && !is_dir($dir)) {
            throw new \RuntimeException(\sprintf('Répertoire de données du plugin %s impossible à créer.', $pluginId));
        }

        return $dir;
    }

    /** Efface toutes les données du plugin (désinstallation). */
    public function remove(string $pluginId): void
    {
        SafeZipExtractor::removeTree($this->baseDir.'/'.self::checkedId($pluginId));
    }

    private static function checkedId(string $pluginId): string
    {
        // Même forme que l'identifiant du manifeste : jamais de « .. » ni de séparateur.
        if (1 !== preg_match(PluginManifest::ID_PATTERN, $pluginId)) {
            throw new \InvalidArgumentException('Identifiant de plugin invalide.');
        }

        return $pluginId;
    }
}
