<?php

declare(strict_types=1);

namespace App\Plugin\Lifecycle;

use App\Access\PluginAccessSync;
use App\Entity\InstalledPlugin;
use App\Entity\PluginOperation;
use App\Entity\PluginOperationType;
use App\Plugin\CoreVersion;
use App\Plugin\InvalidPluginException;
use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Marketplace\MarketplaceClient;
use App\Plugin\Package\SafeZipExtractor;
use App\Plugin\Package\SignatureVerifier;
use App\Plugin\Registry\PluginRegistry;
use App\Plugin\Registry\RegistryEntry;
use App\Plugin\Settings\PluginSettings;
use App\Plugin\Storage\PluginStorage;
use App\Repository\InstalledPluginRepository;
use Composer\Semver\Semver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Exécute une opération sur un plugin (appelé uniquement par le worker, une opération à la fois).
 *
 * Chaîne de confiance d'une installation : version publiée sur le market → archive téléchargée depuis
 * l'origine du market → SHA-256 identique → signature Ed25519 d'une clé approuvée → extraction défensive
 * → manifeste valide, cohérent et compatible → bascule atomique du registre.
 */
final readonly class PluginLifecycle
{
    public function __construct(
        private MarketplaceClient $marketplace,
        private SignatureVerifier $signatures,
        private SafeZipExtractor $extractor,
        private RegistryApplier $applier,
        private InstalledPluginRepository $installed,
        private EntityManagerInterface $em,
        private LockFactory $locks,
        private PluginAccessSync $access,
        private PluginSettings $settings,
        private PluginDependencies $dependencies,
        private PluginStorage $storage,
        #[Autowire('%app.plugins_dir%')] private string $pluginsDir,
    ) {
    }

    /** @return string|null version installée à l'issue de l'opération */
    public function run(PluginOperation $operation): ?string
    {
        $lock = $this->locks->createLock('icc-plugin-lifecycle', 900);
        $lock->acquire(true);
        try {
            $this->ensureDirectories();
            $id = $operation->getPluginId();
            $plugin = $this->installed->findOneByPluginId($id);

            return match ($operation->getType()) {
                PluginOperationType::Install => $this->install($id, $operation->getTargetVersion(), $plugin),
                PluginOperationType::Update => $this->update($this->require($plugin), $operation->getTargetVersion()),
                PluginOperationType::Enable => $this->enable($this->require($plugin)),
                PluginOperationType::Disable => $this->disable($this->require($plugin)),
                PluginOperationType::Uninstall => $this->uninstall($this->require($plugin)),
            };
        } finally {
            $lock->release();
        }
    }

    private function install(string $id, ?string $version, ?InstalledPlugin $existing): string
    {
        if (null !== $existing) {
            throw new InvalidPluginException('Ce plugin est déjà installé : utilisez la mise à jour.');
        }

        $release = $this->marketplace->release($id, $version ?? $this->marketplace->plugin($id)['plugin']->latestVersion);
        // Dépendances absentes : installées depuis le market dans la même bascule du registre (dépendances d'abord).
        $plan = $this->plan($id, $release->dependencies, [$id]);
        $plan[$id] = ['version' => $release->version];
        $manifests = $this->fetchAll($plan);
        $manifest = $manifests[$id];

        $this->applyWith($manifests, $this->entriesExcept($id));
        foreach ($manifests as $installed) {
            $this->em->persist(new InstalledPlugin($installed));
        }
        $this->em->flush();
        foreach ($manifests as $installed) {
            $this->access->sync($installed);
        }

        return $manifest->version;
    }

    /**
     * Plugins requis à installer depuis le market (récursivement) : pour chacun, la version publiée la plus récente
     * compatible avec la contrainte et avec le cœur. Un plugin requis déjà installé doit être activé et compatible.
     *
     * @param array<string, string>                 $dependencies identifiant → contrainte
     * @param list<string>                          $chain        plugins en cours de résolution (détection des cycles)
     * @param array<string, array{version: string}> $plan
     *
     * @return array<string, array{version: string}> plugins à installer, dépendances d'abord
     */
    private function plan(string $requiredBy, array $dependencies, array $chain, array $plan = []): array
    {
        foreach ($dependencies as $dependency => $constraint) {
            if (isset($plan[$dependency])) {
                $this->dependencies->assertSatisfied($requiredBy, [$dependency => $constraint], $plan);
                continue;
            }
            if (\in_array($dependency, $chain, true)) {
                throw new InvalidPluginException('Dépendance circulaire entre plugins : {chain}.', ['chain' => implode(' → ', [...$chain, $dependency])]);
            }
            $installed = $this->installed->findOneByPluginId($dependency);
            if (null !== $installed) {
                $this->dependencies->assertUsable($requiredBy, $installed, $constraint);
                continue;
            }
            if (\count($plan) >= PluginManifest::MAX_DEPENDENCIES) {
                throw new InvalidPluginException('Trop de plugins requis à installer en une fois.');
            }

            $candidates = array_filter(
                $this->marketplace->plugin($dependency)['releases'],
                static fn ($r): bool => Semver::satisfies($r->version, $constraint) && Semver::satisfies(CoreVersion::VERSION, $r->coreConstraint),
            );
            $versions = Semver::rsort(array_map(static fn ($r): string => $r->version, $candidates));
            if ([] === $versions) {
                throw new InvalidPluginException('{plugin} requiert {dependency} {constraint} : aucune version compatible sur le market.', ['plugin' => $requiredBy, 'dependency' => $dependency, 'constraint' => $constraint]);
            }
            $release = $this->marketplace->release($dependency, $versions[0]);
            $plan = $this->plan($dependency, $release->dependencies, [...$chain, $dependency], $plan);
            $plan[$dependency] = ['version' => $release->version];
        }

        return $plan;
    }

    /**
     * Télécharge et vérifie chaque plugin du plan ; contrôle les dépendances déclarées par les manifestes (qui font foi).
     *
     * @param array<string, array{version: string}> $plan
     *
     * @return array<string, PluginManifest>
     */
    private function fetchAll(array $plan): array
    {
        $manifests = [];
        try {
            foreach ($plan as $pluginId => ['version' => $version]) {
                $manifests[$pluginId] = $this->fetch($pluginId, $version);
            }
            foreach ($manifests as $manifest) {
                $this->dependencies->assertSatisfied($manifest->name, $manifest->dependencies, $plan, $manifest->optionalDependencies);
                $this->dependencies->assertOptionalDependentsAccept($manifest->id, $manifest->name, $manifest->version);
            }
        } catch (\Throwable $e) {
            $this->discard($manifests);
            throw $e;
        }

        return $manifests;
    }

    /**
     * Bascule du registre avec les nouvelles versions ; en cas d'échec, les fichiers extraits sont supprimés.
     *
     * @param array<string, PluginManifest> $manifests
     * @param list<RegistryEntry>           $others
     */
    private function applyWith(array $manifests, array $others): void
    {
        $others = array_values(array_filter($others, static fn (RegistryEntry $e): bool => !isset($manifests[$e->id])));
        try {
            $this->applier->apply([...$others, ...array_values(array_map(RegistryEntry::fromManifest(...), $manifests))]);
        } catch (\Throwable $e) {
            $this->discard($manifests);
            throw $e;
        }
    }

    /** @param array<string, PluginManifest> $manifests versions extraites mais pas (encore) installées */
    private function discard(array $manifests): void
    {
        foreach ($manifests as $manifest) {
            if (null !== $this->installed->findOneByPluginId($manifest->id)) {
                continue; // mise à jour : seul le répertoire de la nouvelle version est retiré par l'appelant
            }
            SafeZipExtractor::removeTree($this->versionDir($manifest->id, $manifest->version));
            @rmdir($this->pluginsDir.'/'.$manifest->id); // seulement s'il est vide
        }
    }

    private function update(InstalledPlugin $plugin, ?string $version): string
    {
        $id = $plugin->getPluginId();
        $previous = $plugin->getVersion();
        $version ??= $this->marketplace->plugin($id)['plugin']->latestVersion;
        if ($version === $previous) {
            throw new InvalidPluginException('La version {version} est déjà installée.', ['version' => $version]);
        }
        // Les plugins activés qui dépendent de celui-ci doivent accepter la nouvelle version.
        $this->dependencies->assertDependentsAccept($plugin, $version);

        $plan = [];
        if ($plugin->isEnabled()) {
            $release = $this->marketplace->release($id, $version);
            $plan = $this->plan($plugin->getName(), $release->dependencies, [$id]);
        }
        $added = $this->fetchAll($plan);
        try {
            $manifest = $this->fetch($id, $version);
            if ($plugin->isEnabled()) {
                $this->dependencies->assertSatisfied($manifest->name, $manifest->dependencies, $plan, $manifest->optionalDependencies);
            }
        } catch (\Throwable $e) {
            $this->discard($added);
            SafeZipExtractor::removeTree($this->versionDir($id, $version));
            throw $e;
        }

        if ($plugin->isEnabled()) {
            try {
                $this->applyWith([...$added, $id => $manifest], $this->entriesExcept($id));
            } catch (\Throwable $e) {
                SafeZipExtractor::removeTree($this->versionDir($id, $version));
                throw $e;
            }
        }

        foreach ($added as $installed) {
            $this->em->persist(new InstalledPlugin($installed));
        }
        $plugin->applyManifest($manifest);
        $this->em->flush();
        foreach ($added as $installed) {
            $this->access->sync($installed);
        }
        $this->access->sync($manifest);
        SafeZipExtractor::removeTree($this->versionDir($id, $previous));

        return $version;
    }

    private function enable(InstalledPlugin $plugin): string
    {
        if ($plugin->isEnabled()) {
            throw new InvalidPluginException('Ce plugin est déjà activé.');
        }
        $manifest = PluginManifest::fromFile($this->versionDir($plugin->getPluginId(), $plugin->getVersion()).'/plugin.json');
        $this->assertCompatible($manifest->coreConstraint);
        $this->dependencies->assertSatisfied($manifest->name, $manifest->dependencies, [], $manifest->optionalDependencies);
        $this->dependencies->assertOptionalDependentsAccept($manifest->id, $manifest->name, $manifest->version);

        $this->applier->apply([...$this->entriesExcept($plugin->getPluginId()), RegistryEntry::fromManifest($manifest)]);
        $plugin->setEnabled(true);
        $this->em->flush();

        return $plugin->getVersion();
    }

    private function disable(InstalledPlugin $plugin): string
    {
        if (!$plugin->isEnabled()) {
            throw new InvalidPluginException('Ce plugin est déjà désactivé.');
        }
        $this->dependencies->assertNotRequired($plugin);
        $this->applier->apply($this->entriesExcept($plugin->getPluginId()));
        $plugin->setEnabled(false);
        $this->em->flush();

        return $plugin->getVersion();
    }

    /** Désinstalle le code. Les tables créées par le plugin sont conservées (voir ADR 0003). */
    private function uninstall(InstalledPlugin $plugin): null
    {
        $id = $plugin->getPluginId();
        $this->dependencies->assertNotRequired($plugin, byInstalled: true);
        if ($plugin->isEnabled()) {
            $this->applier->apply($this->entriesExcept($id));
        }
        $this->em->remove($plugin);
        $this->em->flush();
        $this->access->remove($id);
        $this->settings->purge($id); // réglages et secrets du plugin
        $this->storage->remove($id); // données (fichiers) du plugin
        SafeZipExtractor::removeTree($this->pluginsDir.'/'.$id);

        return null;
    }

    /** Télécharge, authentifie et extrait une version ; renvoie son manifeste validé. */
    private function fetch(string $id, string $version): PluginManifest
    {
        $release = $this->marketplace->release($id, $version);
        $this->assertCompatible($release->coreConstraint);
        \assert(null !== $release->sha256 && null !== $release->keyId && null !== $release->signature);

        $archive = $this->pluginsDir.'/.tmp/'.bin2hex(random_bytes(16)).'.zip';
        $staging = $this->pluginsDir.'/.staging/'.bin2hex(random_bytes(16));
        try {
            $sha256 = $this->marketplace->download($release, $archive);
            if (!hash_equals($release->sha256, $sha256)) {
                throw new InvalidPluginException('Empreinte SHA-256 de l\'archive différente de celle publiée.');
            }
            $this->signatures->verify($id, $version, $sha256, $release->keyId, $release->signature);

            $this->extractor->extract($archive, $staging);
            $manifest = PluginManifest::fromFile($staging.'/plugin.json');
            $this->assertConsistent($manifest, $id, $version, $staging);

            $target = $this->versionDir($id, $version);
            if (file_exists($target)) {
                SafeZipExtractor::removeTree($target); // reste d'une tentative échouée : jamais la version active
            }
            if (!is_dir(\dirname($target))) {
                mkdir(\dirname($target), 0o755);
            }
            if (!rename($staging, $target)) {
                throw new \RuntimeException('Déplacement du plugin impossible.');
            }

            return $manifest;
        } finally {
            @unlink($archive);
            if (is_dir($staging)) {
                SafeZipExtractor::removeTree($staging);
            }
        }
    }

    private function assertConsistent(PluginManifest $manifest, string $id, string $version, string $dir): void
    {
        if ($manifest->id !== $id || $manifest->version !== $version) {
            throw new InvalidPluginException('Le manifeste ne correspond pas au plugin ou à la version demandés.');
        }
        $this->assertCompatible($manifest->coreConstraint);

        if (null !== $manifest->backendNamespace && null !== $manifest->backendBundle) {
            $class = substr($manifest->backendBundle, \strlen($manifest->backendNamespace));
            if (!is_file($dir.'/backend/src/'.$class.'.php')) {
                throw new InvalidPluginException('Classe du bundle introuvable dans backend/src.');
            }
            foreach (PluginRegistry::load($this->pluginsDir)->entries() as $entry) {
                if ($entry->id !== $id && $entry->namespace === $manifest->backendNamespace) {
                    throw new InvalidPluginException('Espace de noms PHP déjà utilisé par le plugin {plugin}.', ['plugin' => $entry->id]);
                }
            }
        }
        if (null !== $manifest->frontendRemoteEntry) {
            $remoteEntry = $dir.'/frontend/'.$manifest->frontendRemoteEntry;
            try {
                $remote = is_file($remoteEntry) ? json_decode((string) file_get_contents($remoteEntry), true, 32, \JSON_THROW_ON_ERROR) : null;
            } catch (\JsonException) {
                $remote = null;
            }
            // Le nom du remote Native Federation est l'identifiant du plugin : pas de collision avec l'hôte ni un autre plugin.
            if (!\is_array($remote) || ($remote['name'] ?? null) !== $id) {
                throw new InvalidPluginException('frontend.remoteEntry absent ou dont le nom n\'est pas "{name}".', ['name' => $id]);
            }
        }
    }

    private function assertCompatible(string $constraint): void
    {
        if (!Semver::satisfies(CoreVersion::VERSION, $constraint)) {
            throw new InvalidPluginException('Plugin incompatible avec Imperium Clan Central {version} (requiert {constraint}).', ['version' => CoreVersion::VERSION, 'constraint' => $constraint]);
        }
    }

    /** @return list<RegistryEntry> */
    private function entriesExcept(string $id): array
    {
        return array_values(array_filter(PluginRegistry::load($this->pluginsDir)->entries(), static fn (RegistryEntry $e): bool => $e->id !== $id));
    }

    private function versionDir(string $id, string $version): string
    {
        return $this->pluginsDir.'/'.$id.'/'.$version;
    }

    private function require(?InstalledPlugin $plugin): InstalledPlugin
    {
        return $plugin ?? throw new InvalidPluginException('Ce plugin n\'est pas installé.');
    }

    private function ensureDirectories(): void
    {
        foreach ([$this->pluginsDir, $this->pluginsDir.'/.tmp', $this->pluginsDir.'/.staging'] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0o755, true) && !is_dir($dir)) {
                throw new \RuntimeException('Volume des plugins inaccessible en écriture.');
            }
        }
    }
}
