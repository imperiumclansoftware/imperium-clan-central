<?php

declare(strict_types=1);

namespace App\Plugin\Lifecycle;

use App\Entity\InstalledPlugin;
use App\Plugin\InvalidPluginException;
use App\Repository\InstalledPluginRepository;
use Composer\Semver\Semver;

/**
 * Règles de dépendance entre plugins installés (ADR 0010) :
 *  - un plugin n'est installé, mis à jour ou activé que si chaque plugin requis est installé, activé et dans une
 *    version qui satisfait la contrainte déclarée (les dépendances absentes sont installées depuis le market) ;
 *  - un plugin requis par un plugin activé ne peut être ni désactivé, ni mis à jour vers une version incompatible ;
 *  - un plugin requis par un plugin installé ne peut pas être désinstallé.
 * Dépendances facultatives (ADR 0012) : jamais installées ni exigées ; mais un plugin facultatif activé (ou installé
 * par la même opération) doit être dans une version acceptée par chaque plugin activé qui le déclare.
 */
final readonly class PluginDependencies
{
    public function __construct(
        private InstalledPluginRepository $installed,
    ) {
    }

    /**
     * Vérifie que les plugins requis sont installés, activés et compatibles.
     *
     * @param array<string, string>                 $dependencies identifiant → contrainte
     * @param array<string, array{version: string}> $planned      plugins installés par la même opération
     * @param array<string, string>                 $optional     dépendances facultatives : identifiant → contrainte
     */
    public function assertSatisfied(string $pluginName, array $dependencies, array $planned = [], array $optional = []): void
    {
        foreach ($optional as $id => $constraint) {
            $version = $planned[$id]['version'] ?? null;
            $name = $id;
            if (null === $version) {
                $dependency = $this->installed->findOneByPluginId($id);
                if (null === $dependency || !$dependency->isEnabled()) {
                    continue; // absent ou désactivé : le plugin s'en passe
                }
                $version = $dependency->getVersion();
                $name = $dependency->getName();
            }
            if (!Semver::satisfies($version, $constraint)) {
                throw new InvalidPluginException('{plugin} fonctionne avec {dependency} {constraint} ; la version {version} est activée : mettez {dependency} à jour ou désactivez-le.', ['plugin' => $pluginName, 'dependency' => $name, 'constraint' => $constraint, 'version' => $version]);
            }
        }
        foreach ($dependencies as $id => $constraint) {
            if (isset($planned[$id])) {
                if (!Semver::satisfies($planned[$id]['version'], $constraint)) {
                    throw new InvalidPluginException('{plugin} requiert {dependency} {constraint} : version {version} retenue.', ['plugin' => $pluginName, 'dependency' => $id, 'constraint' => $constraint, 'version' => $planned[$id]['version']]);
                }
                continue;
            }
            $dependency = $this->installed->findOneByPluginId($id);
            if (null === $dependency) {
                throw new InvalidPluginException('{plugin} requiert le plugin {dependency} {constraint}, qui n’est pas installé.', ['plugin' => $pluginName, 'dependency' => $id, 'constraint' => $constraint]);
            }
            $this->assertUsable($pluginName, $dependency, $constraint);
        }
    }

    /** Plugin requis déjà installé : il doit être activé et dans une version compatible. */
    public function assertUsable(string $pluginName, InstalledPlugin $dependency, string $constraint): void
    {
        if (!Semver::satisfies($dependency->getVersion(), $constraint)) {
            throw new InvalidPluginException('{plugin} requiert {dependency} {constraint} ; la version {version} est installée : mettez {dependency} à jour.', ['plugin' => $pluginName, 'dependency' => $dependency->getName(), 'constraint' => $constraint, 'version' => $dependency->getVersion()]);
        }
        if (!$dependency->isEnabled()) {
            throw new InvalidPluginException('{plugin} requiert {dependency}, qui est désactivé : activez-le d’abord.', ['plugin' => $pluginName, 'dependency' => $dependency->getName()]);
        }
    }

    /**
     * Plugins installés qui déclarent dépendre de $pluginId.
     *
     * @return list<InstalledPlugin>
     */
    public function dependentsOf(string $pluginId, bool $enabledOnly = false): array
    {
        return array_values(array_filter(
            $this->installed->findAllOrdered(),
            static fn (InstalledPlugin $p): bool => isset($p->getDependencies()[$pluginId]) && (!$enabledOnly || $p->isEnabled()),
        ));
    }

    /** Désactivation (ou désinstallation) : aucun plugin activé — ou installé — ne doit en dépendre. */
    public function assertNotRequired(InstalledPlugin $plugin, bool $byInstalled = false): void
    {
        $dependents = $this->dependentsOf($plugin->getPluginId(), enabledOnly: !$byInstalled);
        if ([] === $dependents) {
            return;
        }
        $names = implode(', ', array_map(static fn (InstalledPlugin $p): string => $p->getName(), $dependents));

        throw $byInstalled ? new InvalidPluginException('{plugin} est requis par {dependents} : désinstallez d’abord ces plugins.', ['plugin' => $plugin->getName(), 'dependents' => $names]) : new InvalidPluginException('{plugin} est requis par {dependents} : désactivez d’abord ces plugins.', ['plugin' => $plugin->getName(), 'dependents' => $names]);
    }

    /** Mise à jour de $plugin vers $version : chaque plugin activé qui en dépend doit accepter cette version. */
    public function assertDependentsAccept(InstalledPlugin $plugin, string $version): void
    {
        foreach ($this->dependentsOf($plugin->getPluginId(), enabledOnly: true) as $dependent) {
            $constraint = $dependent->getDependencies()[$plugin->getPluginId()];
            if (!Semver::satisfies($version, $constraint)) {
                throw new InvalidPluginException('{dependent} requiert {plugin} {constraint} : la version {version} n’est pas compatible.', ['dependent' => $dependent->getName(), 'plugin' => $plugin->getName(), 'constraint' => $constraint, 'version' => $version]);
            }
        }
        $this->assertOptionalDependentsAccept($plugin->getPluginId(), $plugin->getName(), $version);
    }

    /**
     * Installation, activation ou mise à jour de $pluginId en $version : chaque plugin activé qui le déclare en
     * dépendance facultative doit accepter cette version (il l'utiliserait dès son activation).
     */
    public function assertOptionalDependentsAccept(string $pluginId, string $pluginName, string $version): void
    {
        foreach ($this->installed->findAllOrdered() as $dependent) {
            $constraint = $dependent->getOptionalDependencies()[$pluginId] ?? null;
            if (null !== $constraint && $dependent->isEnabled() && !Semver::satisfies($version, $constraint)) {
                throw new InvalidPluginException('{dependent} fonctionne avec {plugin} {constraint} : la version {version} n’est pas compatible.', ['dependent' => $dependent->getName(), 'plugin' => $pluginName, 'constraint' => $constraint, 'version' => $version]);
            }
        }
    }
}
