<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Access\CorePermissions;
use App\Docs\MarkdownRenderer;
use App\Entity\InstalledPlugin;
use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Manifest\PluginPermission;
use App\Plugin\Manifest\PluginRole;
use App\Repository\InstalledPluginRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Documentation technique des plugins installés, pour les développeurs et administrateurs :
 * fiche générée (type, droits, rôles, pages, routes d'API et droits exigés) + pages Markdown du dossier docs/ du paquet.
 */
#[Route('/api/admin/docs')]
#[IsGranted(CorePermissions::DOCS)]
final class PluginDocsController extends AbstractController
{
    private const int MAX_PAGE_BYTES = 256 * 1024;
    private const string SLUG = '[a-z0-9][a-z0-9-]{0,63}';

    public function __construct(
        private readonly InstalledPluginRepository $installed,
        private readonly RouterInterface $router,
        private readonly MarkdownRenderer $markdown,
        #[Autowire('%app.plugins_dir%')] private readonly string $pluginsDir,
    ) {
    }

    #[Route('', name: 'admin_docs_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(array_map(fn (InstalledPlugin $p): array => [
            'id' => $p->getPluginId(),
            'name' => $p->getName(),
            'version' => $p->getVersion(),
            'type' => $p->getType()->value,
            'enabled' => $p->isEnabled(),
            'description' => $p->getDescription(),
            'pages' => \count($this->pages($p)),
        ], $this->installed->findAllOrdered()));
    }

    #[Route('/{pluginId}', name: 'admin_docs_show', requirements: ['pluginId' => '[a-z0-9.-]{3,64}'], methods: ['GET'])]
    public function show(string $pluginId): JsonResponse
    {
        $plugin = $this->plugin($pluginId);
        $manifest = PluginManifest::fromFile($this->dir($plugin).'/plugin.json');
        $base = 'admin' === $manifest->type->value ? '/admin/p/' : '/p/';

        return $this->json([
            'id' => $manifest->id,
            'name' => $manifest->name,
            'version' => $manifest->version,
            'type' => $manifest->type->value,
            'vendor' => $manifest->vendor,
            'description' => $manifest->description,
            'core' => $manifest->coreConstraint,
            'enabled' => $plugin->isEnabled(),
            'backend' => null === $manifest->backendNamespace ? null : [
                'namespace' => $manifest->backendNamespace,
                'bundle' => $manifest->backendBundle,
                'apiPrefix' => '/api/ext/'.$manifest->id,
            ],
            'frontend' => null === $manifest->frontendRemoteEntry ? null : [
                'remote' => $manifest->id,
                'exposedModule' => $manifest->frontendExposedModule,
                'pages' => array_map(static fn ($m): array => [
                    'label' => $m->label,
                    'route' => rtrim($base.$manifest->id.'/'.$m->path, '/'),
                    'permission' => null === $m->permission ? null : $manifest->permissionCode($m->permission),
                ], $manifest->menu),
                'widgetsModule' => $manifest->frontendWidgetsModule,
                'widgets' => array_map(static fn ($w): array => [
                    'code' => $w->code,
                    'type' => str_replace('.', '_', $manifest->id).'--'.$w->code,
                    'title' => $w->title,
                    'permission' => null === $w->permission ? null : $manifest->permissionCode($w->permission),
                ], $manifest->widgets),
            ],
            'permissions' => array_map(static fn (PluginPermission $p): array => [
                'code' => $manifest->permissionCode($p->code), 'label' => $p->label, 'description' => $p->description,
            ], $manifest->permissions),
            'roles' => array_map(static fn (PluginRole $r): array => [
                'code' => $manifest->roleCode($r->code), 'name' => $r->name, 'description' => $r->description,
                'permissions' => array_map($manifest->permissionCode(...), $r->permissions),
            ], $manifest->roles),
            'routes' => $plugin->isEnabled() ? $this->routes($manifest) : [],
            'pages' => $this->pages($plugin),
        ]);
    }

    #[Route('/{pluginId}/pages/{slug}', name: 'admin_docs_page', requirements: ['pluginId' => '[a-z0-9.-]{3,64}', 'slug' => self::SLUG], methods: ['GET'])]
    public function page(string $pluginId, string $slug): JsonResponse
    {
        $plugin = $this->plugin($pluginId);
        $page = array_values(array_filter($this->pages($plugin), static fn (array $p): bool => $p['slug'] === $slug))[0] ?? null;
        $file = null === $page ? null : $this->docFile($plugin, $slug);
        if (null === $page || null === $file || filesize($file) > self::MAX_PAGE_BYTES) {
            throw $this->createNotFoundException();
        }

        return $this->json(['slug' => $slug, 'title' => $page['title'], 'html' => $this->markdown->toHtml((string) file_get_contents($file))]);
    }

    /** @return list<array{slug: string, title: string}> README d'abord, puis docs/*.md (index en tête) */
    private function pages(InstalledPlugin $plugin): array
    {
        $pages = [];
        if (null !== $this->docFile($plugin, 'readme')) {
            $pages[] = ['slug' => 'readme', 'title' => 'Présentation'];
        }
        $files = glob($this->dir($plugin).'/docs/*.md') ?: [];
        usort($files, static fn (string $a, string $b): int => ('index.md' === basename($b)) <=> ('index.md' === basename($a)) ?: strcmp($a, $b));
        foreach ($files as $file) {
            $slug = basename($file, '.md');
            if (1 === preg_match('/^'.self::SLUG.'$/', $slug) && 'readme' !== $slug) {
                $pages[] = ['slug' => $slug, 'title' => self::title($file, $slug)];
            }
        }

        return $pages;
    }

    private function docFile(InstalledPlugin $plugin, string $slug): ?string
    {
        $file = 'readme' === $slug ? $this->dir($plugin).'/README.md' : $this->dir($plugin).'/docs/'.$slug.'.md';

        return is_file($file) && !is_link($file) ? $file : null;
    }

    private static function title(string $file, string $slug): string
    {
        $handle = fopen($file, 'r');
        $line = false === $handle ? false : fgets($handle, 300);
        if (false !== $handle) {
            fclose($handle);
        }

        return \is_string($line) && 1 === preg_match('/^#\s+(.+)$/', trim($line), $m) ? mb_substr($m[1], 0, 80) : ucfirst(str_replace('-', ' ', $slug));
    }

    /**
     * Routes d'API du plugin actif, avec les droits exigés (#[IsGranted] du contrôleur et de la méthode).
     *
     * @return list<array{name: string, methods: list<string>, path: string, permissions: list<string>}>
     */
    private function routes(PluginManifest $manifest): array
    {
        $prefix = 'plugin_'.PluginManifest::slug($manifest->id).'_';
        $routes = [];
        foreach ($this->router->getRouteCollection()->all() as $name => $route) {
            if (!str_starts_with($name, $prefix)) {
                continue;
            }
            $routes[] = [
                'name' => $name,
                'methods' => array_values($route->getMethods()) ?: ['ANY'],
                'path' => $route->getPath(),
                'permissions' => self::grantedAttributes($route->getDefault('_controller')),
            ];
        }
        usort($routes, static fn (array $a, array $b): int => [$a['path'], $a['methods']] <=> [$b['path'], $b['methods']]);

        return $routes;
    }

    /** @return list<string> */
    private static function grantedAttributes(mixed $controller): array
    {
        if (!\is_string($controller) || !str_contains($controller, '::')) {
            return [];
        }
        [$class, $method] = explode('::', $controller, 2);
        if (!class_exists($class) || !method_exists($class, $method)) {
            return [];
        }
        $attributes = [
            ...(new \ReflectionClass($class))->getAttributes(IsGranted::class),
            ...(new \ReflectionMethod($class, $method))->getAttributes(IsGranted::class),
        ];
        $granted = [];
        foreach ($attributes as $attribute) {
            $value = $attribute->newInstance()->attribute;
            if (\is_string($value)) {
                $granted[] = $value;
            }
        }

        return array_values(array_unique($granted));
    }

    private function plugin(string $pluginId): InstalledPlugin
    {
        $plugin = 1 === preg_match(PluginManifest::ID_PATTERN, $pluginId) ? $this->installed->findOneByPluginId($pluginId) : null;

        return $plugin ?? throw $this->createNotFoundException();
    }

    private function dir(InstalledPlugin $plugin): string
    {
        return $this->pluginsDir.'/'.$plugin->getPluginId().'/'.$plugin->getVersion();
    }
}
