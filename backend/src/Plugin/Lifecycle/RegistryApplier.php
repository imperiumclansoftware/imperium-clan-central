<?php

declare(strict_types=1);

namespace App\Plugin\Lifecycle;

use App\I18n\Translator;
use App\Plugin\InvalidPluginException;
use App\Plugin\Registry\PluginRegistry;
use App\Plugin\Registry\RegistryEntry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Bascule atomique vers un nouveau jeu de plugins activés :
 *  1. écrit registry.next.json (candidat) ;
 *  2. dans des sous-processus qui lisent le candidat (ICC_PLUGIN_REGISTRY) : cache:warmup, puis migrations ;
 *  3. si tout réussit, renomme le candidat en registry.json : les requêtes suivantes chargent le nouveau
 *     conteneur, déjà compilé dans son propre répertoire de cache. Sinon le registre actif est intact.
 */
class RegistryApplier
{
    private bool $restartRequired = false;

    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
        #[Autowire('%app.plugins_dir%')] private readonly string $pluginsDir,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param list<RegistryEntry> $entries */
    public function apply(array $entries): void
    {
        PluginRegistry::write($this->pluginsDir, $entries, PluginRegistry::CANDIDATE_FILE);

        try {
            $this->run(['cache:warmup'], Translator::mark('Le préchauffage du cache avec ce plugin a échoué : {detail}'));
            $this->run(['doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration'], Translator::mark('Les migrations de base de données ont échoué : {detail}'));
        } catch (\Throwable $e) {
            @unlink($this->pluginsDir.'/'.PluginRegistry::CANDIDATE_FILE);
            throw $e;
        }

        if (!rename($this->pluginsDir.'/'.PluginRegistry::CANDIDATE_FILE, $this->pluginsDir.'/'.PluginRegistry::FILE)) {
            throw new \RuntimeException('Bascule du registre des plugins impossible.');
        }
        $this->restartRequired = true;
    }

    /** Le worker courant a chargé l'ancien conteneur : il doit redémarrer pour voir les handlers des plugins. */
    public function isRestartRequired(): bool
    {
        return $this->restartRequired;
    }

    /** Première ligne utile d'une sortie console Symfony (message de l'exception), sinon les dernières lignes. */
    private static function summarize(string $output): string
    {
        $lines = array_values(array_filter(array_map(trim(...), explode("\n", $output)), static fn (string $l): bool => '' !== $l));
        foreach ($lines as $i => $line) {
            if (1 === preg_match('/Uncaught (?:\S+: )?(.+)$/', $line, $m)) {
                return $m[1];
            }
            if (1 === preg_match('/^In \S+ line \d+:$/', $line) && isset($lines[$i + 1])) {
                return $lines[$i + 1];
            }
        }

        return implode(' ', \array_slice($lines, -3));
    }

    /** @param list<string> $command */
    private function run(array $command, string $failure): void
    {
        $process = new Process(
            [\PHP_BINARY, $this->projectDir.'/bin/console', ...$command, '--env='.$this->environment],
            $this->projectDir,
            ['ICC_PLUGIN_REGISTRY' => PluginRegistry::CANDIDATE_FILE, 'ICC_SAFE_MODE' => '0'],
            timeout: 600,
        );
        $process->run();

        if (!$process->isSuccessful()) {
            $output = trim($process->getErrorOutput()."\n".$process->getOutput());
            $this->logger->error('Plugin : échec de "{command}".', ['command' => implode(' ', $command), 'output' => mb_substr($output, -4000)]);
            $hint = mb_substr(self::summarize($output), 0, 400);

            // $failure : message source contenant {detail}, marqué Translator::mark() à l'appel (extraction).
            throw new InvalidPluginException($failure, ['detail' => '' !== $hint ? $hint : '—']);
        }
    }
}
