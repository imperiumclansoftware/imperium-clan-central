<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Access\CorePermissions;
use App\Controller\ApiErrors;
use App\Dto\InstalledPluginOutput;
use App\Dto\PluginOperationInput;
use App\Dto\PluginOperationOutput;
use App\Entity\InstalledPlugin;
use App\Entity\PluginOperation;
use App\Entity\PluginOperationType;
use App\Entity\User;
use App\I18n\Translator;
use App\Message\PluginOperationMessage;
use App\Plugin\InvalidPluginException;
use App\Plugin\Lifecycle\PluginDependencies;
use App\Plugin\Marketplace\MarketplaceClient;
use App\Plugin\Marketplace\MarketplaceException;
use App\Plugin\Settings\PluginSettings;
use App\Repository\InstalledPluginRepository;
use App\Repository\PluginOperationRepository;
use App\Security\DataCipher;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Plugins installés et opérations (asynchrones : 202 puis suivi de l'opération). */
#[Route('/api/admin')]
#[IsGranted(CorePermissions::PLUGINS)]
final class PluginAdminController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly InstalledPluginRepository $installed,
        private readonly PluginOperationRepository $operations,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $bus,
        private readonly MarketplaceClient $marketplace,
        private readonly PluginSettings $settings,
        private readonly DataCipher $cipher,
        private readonly PluginDependencies $dependencies,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
    ) {
    }

    #[Route('/plugins', name: 'admin_plugin_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $plugins = $this->installed->findAllOrdered();
        try {
            // Signalement des retraits décidés par le market (simple avertissement : rien n'est désactivé ici).
            $status = $this->marketplace->status(array_map(static fn ($p): string => $p->getPluginId(), $plugins));
        } catch (MarketplaceException) {
            $status = [];
        }

        $byId = [];
        foreach ($plugins as $p) {
            $byId[$p->getPluginId()] = $p;
        }

        return $this->json(array_map(fn ($p): InstalledPluginOutput => InstalledPluginOutput::fromEntity($p, $this->translator, $status[$p->getPluginId()] ?? null, $this->settings->isComplete($p->getPluginId()), $byId), $plugins));
    }

    /** Réglages déclarés par un plugin installé ; libellés traduits, secrets jamais renvoyés. */
    #[Route('/plugins/{pluginId}/settings', name: 'admin_plugin_settings', requirements: ['pluginId' => '[a-z0-9.-]{3,64}'], methods: ['GET'])]
    public function settings(string $pluginId): JsonResponse
    {
        if (null === $this->installed->findOneByPluginId($pluginId)) {
            throw $this->createNotFoundException();
        }

        return $this->json(['settings' => array_map(fn (array $s): array => $this->translateSetting($s, $pluginId), $this->settings->describe($pluginId)), 'complete' => $this->settings->isComplete($pluginId)]);
    }

    #[Route('/plugins/{pluginId}/settings', name: 'admin_plugin_settings_save', requirements: ['pluginId' => '[a-z0-9.-]{3,64}'], methods: ['PUT'])]
    public function saveSettings(string $pluginId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        if (null === $this->installed->findOneByPluginId($pluginId)) {
            throw $this->createNotFoundException();
        }
        $values = $request->toArray()['values'] ?? null;
        if (!\is_array($values) || \count($values) > 30 || array_is_list($values) && [] !== $values) {
            return $this->error('Réglages invalides.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $values = array_combine(array_map(strval(...), array_keys($values)), array_values($values));
        if ($this->settings->hasSecrets($pluginId) && !$this->cipher->isConfigured()) {
            return $this->error('ICC_DATA_KEY n’est pas configurée : impossible de stocker le mot de passe chiffré.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $this->settings->save($pluginId, $values);
        } catch (InvalidPluginException $e) {
            return $this->error($e, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        // Journal d'audit : quels réglages ont changé, jamais leurs valeurs.
        $this->audit->info('Réglages de plugin modifiés.', ['plugin' => $pluginId, 'codes' => array_keys($values), 'user' => $user->getUserIdentifier()]);

        return $this->settings($pluginId);
    }

    /**
     * @param array<string, mixed> $setting
     *
     * @return array<string, mixed>
     */
    private function translateSetting(array $setting, string $domain): array
    {
        foreach (['label', 'description'] as $key) {
            if (\is_string($setting[$key] ?? null) && '' !== $setting[$key]) {
                $setting[$key] = $this->trans($setting[$key], [], $domain);
            }
        }
        if (\is_array($setting['choices'] ?? null)) {
            $setting['choices'] = array_map(fn (mixed $c): array => [
                'value' => \is_array($c) ? ($c['value'] ?? '') : '',
                'label' => \is_array($c) && \is_string($c['label'] ?? null) ? $this->trans($c['label'], [], $domain) : '',
            ], $setting['choices']);
        }

        return $setting;
    }

    #[Route('/plugin-operations', name: 'admin_plugin_operation_list', methods: ['GET'])]
    public function operations(#[MapQueryParameter] int $limit = 20): JsonResponse
    {
        return $this->json(array_map(fn (PluginOperation $o): PluginOperationOutput => $this->operationOutput($o), $this->operations->findRecent($limit)));
    }

    #[Route('/plugin-operations/{id}', name: 'admin_plugin_operation_show', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    public function operation(PluginOperation $operation): JsonResponse
    {
        return $this->json($this->operationOutput($operation));
    }

    #[Route('/plugin-operations', name: 'admin_plugin_operation_create', methods: ['POST'])]
    public function request(#[CurrentUser] User $user, #[MapRequestPayload] PluginOperationInput $input): JsonResponse
    {
        \assert(null !== $input->type);
        $plugin = $this->installed->findOneByPluginId($input->pluginId);

        $conflict = match ($input->type) {
            PluginOperationType::Install => null !== $plugin ? Translator::mark('Ce plugin est déjà installé.') : null,
            PluginOperationType::Update => null === $plugin ? Translator::mark('Ce plugin n\'est pas installé.') : null,
            PluginOperationType::Enable => null === $plugin ? Translator::mark('Ce plugin n\'est pas installé.') : ($plugin->isEnabled() ? Translator::mark('Ce plugin est déjà activé.') : null),
            PluginOperationType::Disable => null === $plugin ? Translator::mark('Ce plugin n\'est pas installé.') : (!$plugin->isEnabled() ? Translator::mark('Ce plugin est déjà désactivé.') : null),
            PluginOperationType::Uninstall => null === $plugin ? Translator::mark('Ce plugin n\'est pas installé.') : null,
        } ?? ($this->operations->hasUnfinishedFor($input->pluginId) ? Translator::mark('Une opération est déjà en cours pour ce plugin.') : null);

        if (null !== $conflict) {
            return $this->error($conflict, Response::HTTP_CONFLICT);
        }
        // Dépendances entre plugins installés : refus immédiat (le worker revérifie au moment d'exécuter).
        try {
            if (null !== $plugin) {
                match ($input->type) {
                    PluginOperationType::Enable => $this->enableCheck($plugin),
                    PluginOperationType::Disable => $this->dependencies->assertNotRequired($plugin),
                    PluginOperationType::Uninstall => $this->dependencies->assertNotRequired($plugin, byInstalled: true),
                    default => null,
                };
            }
        } catch (InvalidPluginException $e) {
            return $this->error($e, Response::HTTP_CONFLICT);
        }

        $version = \in_array($input->type, [PluginOperationType::Install, PluginOperationType::Update], true) ? $input->version : null;
        $operation = new PluginOperation($input->type, $input->pluginId, $version, $user);
        $this->em->persist($operation);
        $this->em->flush();
        $this->bus->dispatch(new PluginOperationMessage((string) $operation->getId()));

        return $this->json($this->operationOutput($operation), Response::HTTP_ACCEPTED);
    }

    /** Activation : plugins requis activés et compatibles, plugins facultatifs activés compatibles (ADR 0012). */
    private function enableCheck(InstalledPlugin $plugin): void
    {
        $this->dependencies->assertSatisfied($plugin->getName(), $plugin->getDependencies(), [], $plugin->getOptionalDependencies());
        $this->dependencies->assertOptionalDependentsAccept($plugin->getPluginId(), $plugin->getName(), $plugin->getVersion());
    }

    private function operationOutput(PluginOperation $operation): PluginOperationOutput
    {
        return PluginOperationOutput::fromEntity($operation, fn (string $source, array $parameters): string => $this->trans($source, $parameters));
    }
}
