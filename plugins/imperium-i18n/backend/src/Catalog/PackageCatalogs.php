<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Catalog;

use App\Repository\InstalledPluginRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Chaînes livrées avec le code : i18n/sources.json (chaînes traduisibles, produites par tools/i18n/extract.mjs)
 * et i18n/<langue>.json (traductions fournies par l'éditeur), pour le cœur et chaque plugin activé.
 * Les fichiers sont lus comme des données (JSON borné) : seules des paires chaîne → chaîne sont retenues.
 */
final class PackageCatalogs implements ResetInterface
{
    public const string CORE = 'core';
    private const int MAX_FILE_BYTES = 4 * 1024 * 1024;
    private const int MAX_STRINGS = 5000;

    /** @var array<string, array{domain: string, name: string, dir: string, version: string}>|null */
    private ?array $domains = null;
    /** @var array<string, list<string>> */
    private array $sources = [];

    public function __construct(
        private readonly InstalledPluginRepository $plugins,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%app.plugins_dir%')] private readonly string $pluginsDir,
    ) {
    }

    /** @return array<string, array{domain: string, name: string, dir: string, version: string}> domaine → description (cœur d'abord) */
    public function domains(): array
    {
        if (null === $this->domains) {
            $this->domains = [self::CORE => ['domain' => self::CORE, 'name' => 'Imperium Clan Central', 'dir' => $this->projectDir.'/i18n', 'version' => '']];
            foreach ($this->plugins->findEnabled() as $plugin) {
                $this->domains[$plugin->getPluginId()] = [
                    'domain' => $plugin->getPluginId(),
                    'name' => $plugin->getName(),
                    'dir' => $this->pluginsDir.'/'.$plugin->getPluginId().'/'.$plugin->getVersion().'/i18n',
                    'version' => $plugin->getVersion(),
                ];
            }
        }

        return $this->domains;
    }

    public function has(string $domain): bool
    {
        return isset($this->domains()[$domain]);
    }

    /** Empreinte des domaines et de leurs versions : change à chaque installation, mise à jour ou (dés)activation. */
    public function fingerprint(): string
    {
        return hash('xxh3', implode('|', array_map(static fn (array $d): string => $d['domain'].'@'.$d['version'], $this->domains())));
    }

    /** @return list<string> textes sources du domaine */
    public function sources(string $domain): array
    {
        if (!isset($this->sources[$domain])) {
            $data = $this->read($domain, 'sources');
            $list = \is_array($data['sources'] ?? null) ? $data['sources'] : [];
            $this->sources[$domain] = array_values(array_unique(array_filter(
                \array_slice($list, 0, self::MAX_STRINGS),
                static fn (mixed $s): bool => \is_string($s) && '' !== $s && mb_strlen($s) <= 2000,
            )));
        }

        return $this->sources[$domain];
    }

    /** @return array<string, string> traductions livrées (texte source → traduction), limitées aux sources connues */
    public function packaged(string $domain, string $locale): array
    {
        $data = $this->read($domain, $locale);
        $known = array_flip($this->sources($domain));
        $out = [];
        foreach (\is_array($data['translations'] ?? null) ? $data['translations'] : [] as $source => $translation) {
            if (\is_string($source) && \is_string($translation) && '' !== $translation && isset($known[$source]) && mb_strlen($translation) <= 2000) {
                $out[$source] = $translation;
            }
        }

        return $out;
    }

    public function reset(): void
    {
        $this->domains = null;
        $this->sources = [];
    }

    /** @return array<mixed> */
    private function read(string $domain, string $name): array
    {
        $dir = $this->domains()[$domain]['dir'] ?? null;
        if (null === $dir || 1 !== preg_match('/^(sources|[a-z]{2,3}(-[A-Z]{2})?)$/', $name)) {
            return [];
        }
        $file = $dir.'/'.$name.'.json';
        if (!is_file($file) || is_link($file) || filesize($file) > self::MAX_FILE_BYTES) {
            return [];
        }
        try {
            $data = json_decode((string) file_get_contents($file), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return \is_array($data) ? $data : [];
    }
}
