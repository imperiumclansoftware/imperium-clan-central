<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Access\CorePermissions;
use App\Controller\ApiErrors;
use App\Dto\Admin\MarketplaceSettingsInput;
use App\Dto\Admin\MarketplaceTestInput;
use App\Entity\User;
use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Marketplace\MarketplaceClient;
use App\Plugin\Marketplace\MarketplaceException;
use App\Plugin\Marketplace\MarketplaceRegistration;
use App\Repository\InstalledPluginRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

/** Catalogue du market, relayé par le serveur : le navigateur ne parle jamais directement au market. */
#[Route('/api/admin/marketplace')]
#[IsGranted(CorePermissions::PLUGINS)]
final class MarketplaceController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly MarketplaceClient $marketplace,
        private readonly InstalledPluginRepository $installed,
        private readonly MarketplaceRegistration $registration,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
    ) {
    }

    /** Market utilisé : adresse (imposée ou non par ICC_MARKETPLACE_URL) et clés approuvées depuis l'interface. */
    #[Route('/settings', name: 'admin_marketplace_settings', methods: ['GET'])]
    public function settings(): JsonResponse
    {
        return $this->json(self::withKeysObject($this->registration->describe()));
    }

    /** Test de connexion : rien n'est enregistré, les clés publiées sont affichées pour être vérifiées. */
    #[Route('/test', name: 'admin_marketplace_test', methods: ['POST'])]
    public function test(#[MapRequestPayload] MarketplaceTestInput $input): JsonResponse
    {
        try {
            return $this->json(self::withKeysObject($this->marketplace->probe($input->url)));
        } catch (MarketplaceException $e) {
            return $this->error($e, Response::HTTP_BAD_GATEWAY);
        }
    }

    #[Route('/settings', name: 'admin_marketplace_settings_save', methods: ['PUT'])]
    public function save(#[CurrentUser] User $actor, #[MapRequestPayload] MarketplaceSettingsInput $input): JsonResponse
    {
        try {
            $this->registration->register($input->url, $input->keys);
        } catch (MarketplaceException $e) {
            return $this->error($e, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $described = $this->registration->describe();
        $this->audit->info('Market configuré.', ['by' => (string) $actor->getId(), 'url' => $described['url'], 'keys' => array_keys($described['keys'])]);

        return $this->json(self::withKeysObject($described));
    }

    /** Dépendances : objet JSON, y compris vide (`{}`, pas `[]`). */
    private const array JSON_CONTEXT = [AbstractObjectNormalizer::PRESERVE_EMPTY_OBJECTS => true];

    #[Route('/plugins', name: 'admin_marketplace_list', methods: ['GET'])]
    public function list(#[MapQueryParameter] int $page = 1, #[MapQueryParameter] string $q = ''): JsonResponse
    {
        try {
            $catalog = $this->marketplace->catalog($page, $q);
        } catch (MarketplaceException $e) {
            return $this->error($e, Response::HTTP_BAD_GATEWAY);
        }

        $versions = [];
        foreach ($this->installed->findAllOrdered() as $plugin) {
            $versions[$plugin->getPluginId()] = $plugin->getVersion();
        }

        return $this->json([
            // Textes du market traduits dans le domaine du plugin quand il est installé (catalogue livré avec son paquet).
            'items' => array_map(fn ($item): array => [
                'id' => $item->id,
                'name' => isset($versions[$item->id]) ? $this->trans($item->name, [], $item->id) : $item->name,
                'vendor' => $item->vendor,
                'summary' => isset($versions[$item->id]) ? $this->trans($item->summary, [], $item->id) : $item->summary,
                'latestVersion' => $item->latestVersion,
                'type' => $item->type,
                'dependencies' => (object) $item->dependencies,
                'installedVersion' => $versions[$item->id] ?? null,
            ], $catalog['items']),
            'page' => $catalog['page'],
            'total' => $catalog['total'],
        ], context: self::JSON_CONTEXT);
    }

    #[Route('/plugins/{pluginId}', name: 'admin_marketplace_show', requirements: ['pluginId' => '[a-z0-9.-]{3,64}'], methods: ['GET'])]
    public function show(string $pluginId): JsonResponse
    {
        if (1 !== preg_match(PluginManifest::ID_PATTERN, $pluginId)) {
            throw $this->createNotFoundException();
        }

        try {
            $details = $this->marketplace->plugin($pluginId);
        } catch (MarketplaceException $e) {
            return $this->error($e, Response::HTTP_BAD_GATEWAY);
        }

        return $this->json([
            ...(array) $details['plugin'],
            'dependencies' => (object) $details['plugin']->dependencies,
            'description' => $details['description'],
            'installedVersion' => $this->installed->findOneByPluginId($pluginId)?->getVersion(),
            'releases' => array_map(static fn ($r): array => [
                'version' => $r->version,
                'core' => $r->coreConstraint,
                'publishedAt' => $r->publishedAt?->format(\DATE_ATOM),
                'changelog' => $r->changelog,
                'dependencies' => (object) $r->dependencies,
            ], $details['releases']),
        ], context: self::JSON_CONTEXT);
    }

    /**
     * Clés en objet JSON, même vide (`{}`).
     *
     * @param array{keys: array<string, string>} $data
     *
     * @return array<string, mixed>
     */
    private static function withKeysObject(array $data): array
    {
        return ['keys' => (object) $data['keys']] + $data;
    }
}
