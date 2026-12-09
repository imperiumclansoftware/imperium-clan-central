<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Controller;

use App\Entity\User;
use App\I18n\TranslationProviderInterface;
use Plugin\Imperium\I18n\Catalog\PackageCatalogs;
use Plugin\Imperium\I18n\Catalog\Placeholders;
use Plugin\Imperium\I18n\Catalog\TranslationStore;
use Plugin\Imperium\I18n\Dto\TranslationInput;
use Plugin\Imperium\I18n\Entity\TranslationOrigin;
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

/** Outil de traduction des chaînes, rangées par domaine (cœur, puis un domaine par plugin activé). */
final class TranslationController extends AbstractController
{
    use I18nApi;

    private const int MAX_PAGE_SIZE = 100;
    private const array FILTERS = ['all', 'missing', 'translated'];

    public function __construct(
        private readonly PackageCatalogs $packages,
        private readonly TranslationStore $store,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
    ) {
    }

    /** Langues proposées et, pour la langue demandée, avancement de chaque domaine. */
    #[Route('/overview', name: 'overview', methods: ['GET'])]
    #[IsGranted('imperium.i18n.translate')]
    public function overview(#[MapQueryParameter] string $locale = ''): JsonResponse
    {
        $settings = $this->store->settings();
        $targets = array_values(array_filter($settings->getLocales(), static fn (array $l): bool => TranslationProviderInterface::SOURCE_LOCALE !== $l['code']));
        $codes = array_column($targets, 'code');
        $locale = \in_array($locale, $codes, true) ? $locale : ($codes[0] ?? '');

        $domains = [];
        foreach ($this->packages->domains() as $domain => $info) {
            $sources = $this->packages->sources($domain);
            $translated = '' !== $locale ? \count($this->effective($domain, $locale)) : 0;
            $domains[] = [
                'domain' => $domain,
                'name' => $this->domainName($this->packages, $domain),
                'version' => $info['version'],
                'total' => \count($sources),
                'translated' => $translated,
                'missing' => \count($sources) - $translated,
            ];
        }

        return $this->json([
            'sourceLocale' => TranslationProviderInterface::SOURCE_LOCALE,
            'locales' => $targets,
            'locale' => $locale,
            'domains' => $domains,
        ]);
    }

    /**
     * Chaînes d'une langue, filtrées par domaine (cœur ou plugin ; vide = tous), état (toutes, manquantes,
     * traduites) et texte. Chaque chaîne indique son domaine.
     */
    #[Route('/strings', name: 'strings', methods: ['GET'])]
    #[IsGranted('imperium.i18n.translate')]
    public function strings(
        #[MapQueryParameter] string $domain = '',
        #[MapQueryParameter] string $locale = '',
        #[MapQueryParameter] string $filter = 'all',
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] int $page = 1,
        #[MapQueryParameter] int $size = 50,
    ): JsonResponse {
        if (('' !== $domain && !$this->packages->has($domain)) || !$this->isTarget($locale)) {
            return $this->error('Domaine ou langue inconnus.', Response::HTTP_NOT_FOUND);
        }
        $filter = \in_array($filter, self::FILTERS, true) ? $filter : 'all';
        $size = max(1, min($size, self::MAX_PAGE_SIZE));
        $page = max(1, min($page, 1000));
        $q = mb_strtolower(trim(mb_substr($q, 0, 200)));

        $items = [];
        foreach ('' === $domain ? array_keys($this->packages->domains()) : [$domain] as $current) {
            $name = $this->domainName($this->packages, $current);
            $packaged = $this->packages->packaged($current, $locale);
            $rows = $this->store->rows($current, $locale);
            foreach ($this->packages->sources($current) as $source) {
                $row = $rows[$source] ?? null;
                $translation = $row?->getTranslation() ?? $packaged[$source] ?? '';
                if (('missing' === $filter && '' !== $translation) || ('translated' === $filter && '' === $translation)) {
                    continue;
                }
                if ('' !== $q && !str_contains(mb_strtolower($source), $q) && !str_contains(mb_strtolower($translation), $q)) {
                    continue;
                }
                $items[] = [
                    'domain' => $current,
                    'domainName' => $name,
                    'source' => $source,
                    'translation' => $translation,
                    'packaged' => $packaged[$source] ?? '',
                    'origin' => $row?->getOrigin()->value ?? ('' !== ($packaged[$source] ?? '') ? 'package' : null),
                    'placeholders' => Placeholders::of($source),
                    'updatedAt' => $row?->getUpdatedAt()->format(\DATE_ATOM),
                    'updatedBy' => $row?->getUpdatedBy(),
                ];
            }
        }

        return $this->json(['items' => \array_slice($items, ($page - 1) * $size, $size), 'total' => \count($items), 'page' => $page]);
    }

    #[Route('/strings', name: 'strings_save', methods: ['PUT'])]
    #[IsGranted('imperium.i18n.translate')]
    public function save(#[MapRequestPayload] TranslationInput $input, #[CurrentUser] ?User $user): JsonResponse
    {
        if (!$this->packages->has($input->domain) || !$this->isTarget($input->locale)) {
            return $this->error('Domaine ou langue inconnus.', Response::HTTP_NOT_FOUND);
        }
        if (!\in_array($input->source, $this->packages->sources($input->domain), true)) {
            return $this->error('Chaîne inconnue dans ce domaine.', Response::HTTP_NOT_FOUND);
        }
        $translation = trim($input->translation);
        if ('' !== $translation && !Placeholders::match($input->source, $translation)) {
            return $this->error('La traduction doit reprendre les paramètres du texte source : {names}.', Response::HTTP_UNPROCESSABLE_ENTITY, [
                'names' => implode(', ', array_map(static fn (string $n): string => '{'.$n.'}', Placeholders::of($input->source))) ?: '—',
            ]);
        }

        if ($this->store->put($input->domain, $input->locale, $input->source, $translation, TranslationOrigin::Manual, self::author($user))) {
            $this->store->commit();
            $this->audit->info('Traduction modifiée.', ['domain' => $input->domain, 'locale' => $input->locale, 'cleared' => '' === $translation]);
        }
        $packaged = $this->packages->packaged($input->domain, $input->locale)[$input->source] ?? '';

        return $this->json([
            'domain' => $input->domain,
            'source' => $input->source,
            'translation' => '' !== $translation ? $translation : $packaged,
            'packaged' => $packaged,
            'origin' => '' !== $translation ? TranslationOrigin::Manual->value : ('' !== $packaged ? 'package' : null),
        ]);
    }

    private function isTarget(string $locale): bool
    {
        return TranslationProviderInterface::SOURCE_LOCALE !== $locale
            && \in_array($locale, array_column($this->store->settings()->getLocales(), 'code'), true);
    }

    /** @return array<string, string> traductions effectives (instance puis paquet) */
    private function effective(string $domain, string $locale): array
    {
        $known = array_flip($this->packages->sources($domain));
        $instance = array_map(static fn ($row): string => $row->getTranslation(), $this->store->rows($domain, $locale));

        return array_intersect_key($instance, $known) + $this->packages->packaged($domain, $locale);
    }
}
