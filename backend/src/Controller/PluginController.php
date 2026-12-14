<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ActivePluginOutput;
use App\I18n\Translator;
use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Sdk\ActivePlugins;
use App\Repository\InstalledPluginRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/** Plugins actifs pour l'interface et fichiers de leur partie Angular (utilisateurs connectés). */
final class PluginController extends AbstractController
{
    private const array MIME_TYPES = [
        'js' => 'text/javascript', 'mjs' => 'text/javascript', 'json' => 'application/json', 'css' => 'text/css',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'webp' => 'image/webp', 'jpg' => 'image/jpeg',
        'woff2' => 'font/woff2', 'txt' => 'text/plain',
    ];

    public function __construct(
        private readonly InstalledPluginRepository $installed,
        private readonly Translator $translator,
        private readonly ActivePlugins $loaded,
        #[Autowire('%app.plugins_dir%')] private readonly string $pluginsDir,
    ) {
    }

    #[Route('/api/plugins', name: 'plugin_active_list', methods: ['GET'])]
    public function active(): JsonResponse
    {
        return $this->json(array_values(array_filter(array_map(fn ($p): ?ActivePluginOutput => ActivePluginOutput::fromEntity($p, $this->translator), $this->installed->findEnabled()))));
    }

    /**
     * Plugins réellement chargés par le serveur, y compris ceux sans interface (services) : sert aux dépendances
     * facultatives côté interface (IccPlugins de icc-sdk, ADR 0012).
     */
    #[Route('/api/plugins/loaded', name: 'plugin_loaded_list', methods: ['GET'])]
    public function loaded(): JsonResponse
    {
        return $this->json(array_map(static fn (string $id, string $version): array => ['id' => $id, 'version' => $version], array_keys($this->loaded->all()), array_values($this->loaded->all())));
    }

    #[Route(
        '/api/plugin-assets/{pluginId}/{version}/{path}',
        name: 'plugin_asset',
        requirements: ['pluginId' => '[a-z0-9.-]{3,64}', 'version' => '[0-9A-Za-z.-]{5,32}', 'path' => '[A-Za-z0-9_@./-]{1,255}'],
        methods: ['GET'],
    )]
    public function asset(string $pluginId, string $version, string $path): BinaryFileResponse
    {
        $plugin = $this->installed->findOneByPluginId($pluginId);
        if (null === $plugin || !$plugin->isEnabled() || $plugin->getVersion() !== $version || null === $plugin->getFrontend()
            || 1 !== preg_match(PluginManifest::ID_PATTERN, $pluginId)) {
            throw $this->createNotFoundException();
        }

        foreach (explode('/', $path) as $segment) {
            if ('' === $segment || str_starts_with($segment, '.')) {
                throw $this->createNotFoundException();
            }
        }
        $mime = self::MIME_TYPES[strtolower(pathinfo($path, \PATHINFO_EXTENSION))] ?? null;
        $base = realpath($this->pluginsDir.'/'.$pluginId.'/'.$version.'/frontend');
        $file = realpath($this->pluginsDir.'/'.$pluginId.'/'.$version.'/frontend/'.$path);
        if (null === $mime || false === $base || false === $file || !str_starts_with($file, $base.'/') || !is_file($file)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($file, headers: ['Content-Type' => $mime], autoEtag: true);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE);
        // URL versionnée : contenu immuable, mais réservé aux utilisateurs connectés.
        $response->setPrivate();
        $response->setMaxAge(31536000);
        $response->setImmutable();

        return $response;
    }
}
