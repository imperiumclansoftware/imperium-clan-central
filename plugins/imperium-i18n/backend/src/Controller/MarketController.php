<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Controller;

use App\Entity\User;
use App\Plugin\Marketplace\MarketplaceClient;
use App\Plugin\Marketplace\MarketplaceException;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Imperium\I18n\Catalog\PackageCatalogs;
use Plugin\Imperium\I18n\Catalog\Placeholders;
use Plugin\Imperium\I18n\Catalog\TranslationStore;
use Plugin\Imperium\I18n\Dto\PackInput;
use Plugin\Imperium\I18n\Entity\Contribution;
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

/**
 * Partage via le market : envoi des traductions saisies sur cette instance à la modération (push),
 * import des paquets validés (pull). Un import ne remplace jamais une traduction saisie à la main.
 */
final class MarketController extends AbstractController
{
    use I18nApi;

    public function __construct(
        private readonly MarketplaceClient $market,
        private readonly PackageCatalogs $packages,
        private readonly TranslationStore $store,
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
        #[Autowire('%env(default::ICC_MARKETPLACE_TOKEN)%')] private readonly ?string $token = null,
    ) {
    }

    /** Paquets disponibles pour les domaines de l'instance, et suivi des envois (états rafraîchis auprès du market). */
    #[Route('/market', name: 'market', methods: ['GET'])]
    #[IsGranted('imperium.i18n.publish')]
    public function overview(#[MapQueryParameter] string $locale = ''): JsonResponse
    {
        $locale = 1 === preg_match(MarketplaceClient::LOCALE_PATTERN, $locale) ? $locale : '';
        $error = null;
        $packs = [];
        try {
            foreach ($this->market->translationPacks($locale) as $pack) {
                if ($this->packages->has($pack['domain'])) {
                    $packs[] = [...$pack, 'updatedAt' => $pack['updatedAt']?->format(\DATE_ATOM), 'name' => $this->domainName($this->packages, $pack['domain'])];
                }
            }
            $this->refreshPending();
        } catch (MarketplaceException $e) {
            $error = $this->trans($e->sourceMessage(), $e->messageParameters(), 'core');
        }

        /** @var list<Contribution> $contributions */
        $contributions = $this->em->getRepository(Contribution::class)->findBy([], ['createdAt' => 'DESC'], 50);

        return $this->json([
            'tokenConfigured' => null !== $this->token && '' !== $this->token,
            'domains' => array_map(fn (string $d): array => ['domain' => $d, 'name' => $this->domainName($this->packages, $d)], array_keys($this->packages->domains())),
            'locales' => array_values(array_filter($this->store->settings()->getLocales(), static fn (array $l): bool => 'fr' !== $l['code'])),
            'error' => $error,
            'packs' => $packs,
            'contributions' => array_map(fn (Contribution $c): array => [
                'id' => (string) $c->getId(),
                'domain' => $c->getDomain(),
                'name' => $this->domainName($this->packages, $c->getDomain()),
                'locale' => $c->getLocale(),
                'count' => $c->getCount(),
                'status' => $c->getStatus(),
                'reason' => $c->getReason(),
                'createdAt' => $c->getCreatedAt()->format(\DATE_ATOM),
                'submittedBy' => $c->getSubmittedBy(),
            ], $contributions),
        ]);
    }

    /** Envoie à la modération les traductions saisies sur cette instance pour un domaine et une langue. */
    #[Route('/market/push', name: 'market_push', methods: ['POST'])]
    #[IsGranted('imperium.i18n.publish')]
    public function push(#[MapRequestPayload] PackInput $input, #[CurrentUser] ?User $user): JsonResponse
    {
        if (!$this->packages->has($input->domain)) {
            return $this->error('Domaine ou langue inconnus.', Response::HTTP_NOT_FOUND);
        }
        $known = array_flip($this->packages->sources($input->domain));
        $entries = [];
        foreach ($this->store->rows($input->domain, $input->locale) as $source => $row) {
            if (TranslationOrigin::Manual === $row->getOrigin() && isset($known[$source])) {
                $entries[$source] = $row->getTranslation();
            }
        }
        if ([] === $entries) {
            return $this->error('Aucune traduction saisie sur cette instance à partager pour ce domaine et cette langue.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $this->market->submitTranslations($input->domain, $input->locale, $entries);
        } catch (MarketplaceException $e) {
            return $this->error($e, Response::HTTP_BAD_GATEWAY);
        }
        $contribution = new Contribution($result['id'], $input->domain, $input->locale, \count($entries), $result['status'], self::author($user));
        $this->em->persist($contribution);
        $this->em->flush();
        $this->audit->info('Traductions envoyées au market.', ['domain' => $input->domain, 'locale' => $input->locale, 'count' => \count($entries), 'contribution' => $result['id']]);

        return $this->json(['id' => (string) $contribution->getId(), 'status' => $result['status'], 'count' => \count($entries)], Response::HTTP_ACCEPTED);
    }

    /** Importe un paquet validé : complète les chaînes sans traduction saisie à la main. */
    #[Route('/market/pull', name: 'market_pull', methods: ['POST'])]
    #[IsGranted('imperium.i18n.publish')]
    public function pull(#[MapRequestPayload] PackInput $input, #[CurrentUser] ?User $user): JsonResponse
    {
        if (!$this->packages->has($input->domain) || !\in_array($input->locale, array_column($this->store->settings()->getLocales(), 'code'), true)) {
            return $this->error('Ajoutez d’abord cette langue aux langues proposées.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $pack = $this->market->translationPack($input->domain, $input->locale);
        } catch (MarketplaceException $e) {
            return $this->error($e, Response::HTTP_BAD_GATEWAY);
        }

        $known = array_flip($this->packages->sources($input->domain));
        $imported = 0;
        $skipped = 0;
        foreach ($pack['entries'] as $source => $translation) {
            $translation = trim($translation);
            if (!isset($known[$source]) || '' === $translation || !Placeholders::match($source, $translation)) {
                ++$skipped;
                continue;
            }
            if ($this->store->put($input->domain, $input->locale, $source, $translation, TranslationOrigin::Market, self::author($user))) {
                ++$imported;
            }
        }
        $this->store->commit();
        $this->audit->info('Traductions importées du market.', ['domain' => $input->domain, 'locale' => $input->locale, 'version' => $pack['version'], 'imported' => $imported]);

        return $this->json(['imported' => $imported, 'skipped' => $skipped, 'version' => $pack['version']]);
    }

    /** Rafraîchit l'état des envois en attente (10 au plus par affichage). */
    private function refreshPending(): void
    {
        /** @var list<Contribution> $pending */
        $pending = $this->em->getRepository(Contribution::class)->findBy(['status' => 'pending'], ['createdAt' => 'DESC'], 10);
        foreach ($pending as $contribution) {
            $state = $this->market->contribution($contribution->getMarketId());
            $contribution->refresh($state['status'], $state['reason']);
        }
        $this->em->flush();
    }
}
