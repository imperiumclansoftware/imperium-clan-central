<?php

declare(strict_types=1);

namespace Plugin\Imperium\Celebrities\Controller;

use App\Controller\ApiErrors;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Imperium\Celebrities\Dto\CelebrityInput;
use Plugin\Imperium\Celebrities\Dto\CreditInput;
use Plugin\Imperium\Celebrities\Dto\ImportInput;
use Plugin\Imperium\Celebrities\Entity\Celebrity;
use Plugin\Imperium\Celebrities\Entity\CelebrityCredit;
use Plugin\Imperium\Celebrities\Entity\CelebrityImage;
use Plugin\Imperium\Celebrities\Service\CelebrityImporter;
use Plugin\Imperium\Celebrities\Service\Clean;
use Plugin\Imperium\Celebrities\Service\Gallery;
use Plugin\Imperium\Media\Api\MediaCatalog;
use Plugin\Imperium\Tmdb\Service\Tmdb;
use Plugin\Imperium\Tmdb\Service\TmdbException;
use Plugin\Imperium\Wikipedia\Service\Wikipedia;
use Plugin\Imperium\Wikipedia\Service\WikipediaException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Fiches de célébrités, sous /api/ext/imperium.celebrities/celebrities. Lecture : tout membre connecté ; création,
 * modification, actualisation et suppression : droit `imperium.celebrities.edit`. Médias (filmographie liée) est un
 * plugin facultatif : $media vaut null s'il n'est pas actif.
 */
#[Route('/celebrities', name: 'sheet_')]
final class SheetController extends AbstractController
{
    use ApiErrors;

    public const string PLUGIN = 'imperium.celebrities';
    public const string PERMISSION_EDIT = 'imperium.celebrities.edit';
    private const int PAGE_SIZE = 48;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CelebrityImporter $importer,
        private readonly Gallery $gallery,
        #[Autowire(service: 'limiter.imperium_celebrities_user')] private readonly RateLimiterFactoryInterface $limiter,
        private readonly ?MediaCatalog $media = null,
    ) {
    }

    protected function translationDomain(): string
    {
        return self::PLUGIN;
    }

    /** Sources de données et d'images disponibles, et droits du membre. */
    #[Route('/status', name: 'status', methods: ['GET'])]
    public function status(): JsonResponse
    {
        return $this->json([
            'canEdit' => $this->isGranted(self::PERMISSION_EDIT),
            'sources' => $this->importer->sources(),
            'gallery' => [
                'wikimedia' => $this->gallery->available(CelebrityImage::WIKIMEDIA),
                'immich' => $this->gallery->available(CelebrityImage::IMMICH) && $this->isGranted('imperium.immich.browse'),
                'downloader' => $this->gallery->available(CelebrityImage::DOWNLOADER) && $this->isGranted('imperium.downloader.download'),
            ],
            'media' => null !== $this->media && $this->isGranted('imperium.media.view'),
            'mediaEdit' => null !== $this->media && $this->isGranted('imperium.media.edit'),
        ]);
    }

    /** Fiches triées par nom : ?q=recherche (nom, nom de naissance), ?page=1. */
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(#[MapQueryParameter] string $q = '', #[MapQueryParameter] int $page = 1): JsonResponse
    {
        $page = max(1, min($page, 1000));
        $qb = $this->em->getRepository(Celebrity::class)->createQueryBuilder('c');
        $q = mb_strtolower(trim(mb_substr($q, 0, 100)));
        if ('' !== $q) {
            $qb->where('c.sortName LIKE :q OR LOWER(c.birthName) LIKE :q')->setParameter('q', '%'.addcslashes($q, '%_\\').'%');
        }
        $total = (int) (clone $qb)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();
        /** @var list<Celebrity> $items */
        $items = $qb->orderBy('c.sortName', 'ASC')->addOrderBy('c.id', 'ASC')
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)->setMaxResults(self::PAGE_SIZE)->getQuery()->getResult();

        return $this->json([
            'items' => array_map(fn (Celebrity $c): array => $this->summary($c), $items),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE_SIZE)),
        ]);
    }

    /** Fiches existantes pour des personnes TMDB : ?ids=287,1245 → {"287": {id, name, url}} (distributions de Médias). */
    #[Route('/by-tmdb', name: 'by_tmdb', methods: ['GET'])]
    public function byTmdb(#[MapQueryParameter] string $ids = ''): JsonResponse
    {
        $list = array_values(array_unique(array_map('intval', array_filter(
            \array_slice(explode(',', $ids), 0, 200),
            static fn (string $id): bool => 1 === preg_match('/^[1-9]\d{0,8}$/', $id),
        ))));
        $found = [];
        if ([] !== $list) {
            foreach ($this->em->getRepository(Celebrity::class)->findBy(['tmdbId' => $list]) as $celebrity) {
                $found[(string) $celebrity->getTmdbId()] = ['id' => $celebrity->getId()->toRfc4122(), 'name' => $celebrity->getName(), 'url' => self::url($celebrity)];
            }
        }

        return $this->json((object) $found);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        return $this->json($this->detail($this->find($id)));
    }

    /** Création depuis TMDB ou Wikidata : fiche existante renvoyée (200), sinon créée (201). */
    #[Route('/import', name: 'import', methods: ['POST'])]
    #[IsGranted(self::PERMISSION_EDIT)]
    public function import(#[CurrentUser] User $user, #[MapRequestPayload] ImportInput $input): JsonResponse
    {
        if (!$this->consume($user, 10)) {
            return $this->error('Trop de requêtes : réessayez dans quelques secondes.', Response::HTTP_TOO_MANY_REQUESTS);
        }
        $repository = $this->em->getRepository(Celebrity::class);
        $existing = null !== $input->tmdbId ? $repository->findOneBy(['tmdbId' => $input->tmdbId]) : $repository->findOneBy(['wikidataId' => $input->wikidataId]);
        if ($existing instanceof Celebrity) {
            return $this->json($this->detail($existing));
        }
        try {
            $celebrity = null !== $input->tmdbId ? $this->importer->importTmdb($input->tmdbId, $user) : $this->importer->importWikidata((string) $input->wikidataId, $user);
        } catch (TmdbException $e) {
            return $this->json(['error' => $this->translator->exception($e, Tmdb::PLUGIN)], self::tmdbStatus($e));
        } catch (WikipediaException $e) {
            return $this->json(['error' => $this->translator->exception($e, Wikipedia::PLUGIN)], WikipediaException::NOT_FOUND === $e->kind ? Response::HTTP_NOT_FOUND : Response::HTTP_BAD_GATEWAY);
        }

        return $this->json($this->detail($celebrity), Response::HTTP_CREATED);
    }

    /** Fiche saisie à la main (personnalité absente des sources). */
    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted(self::PERMISSION_EDIT)]
    public function create(#[CurrentUser] User $user, #[MapRequestPayload] CelebrityInput $input): JsonResponse
    {
        if (null !== ($conflict = $this->identifierConflict($input, null))) {
            return $conflict;
        }
        $celebrity = new Celebrity(Clean::text($input->name, 200) ?? '?', $user);
        $celebrity->edit($input->values());
        $celebrity->unlock(Celebrity::EDITABLE); // rien à protéger tant qu'aucune source n'est liée
        $celebrity->setIdentifiers($input->tmdbId, $input->wikidataId, $input->imdbId);
        $this->em->persist($celebrity);
        $this->em->flush();

        return $this->json($this->detail($celebrity), Response::HTTP_CREATED);
    }

    /** Modification : les champs changés sont verrouillés (conservés lors des actualisations). */
    #[Route('/{id}', name: 'update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted(self::PERMISSION_EDIT)]
    public function update(string $id, #[MapRequestPayload] CelebrityInput $input): JsonResponse
    {
        $celebrity = $this->find($id);
        if (null !== ($conflict = $this->identifierConflict($input, $celebrity))) {
            return $conflict;
        }
        $celebrity->edit($input->values());
        $celebrity->setIdentifiers($input->tmdbId, $input->wikidataId, $input->imdbId);
        $this->em->flush();

        return $this->json($this->detail($celebrity));
    }

    /** Actualisation depuis les sources ; ?reset=1 déverrouille d'abord tous les champs. */
    #[Route('/{id}/refresh', name: 'refresh', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted(self::PERMISSION_EDIT)]
    public function refresh(string $id, #[CurrentUser] User $user, #[MapQueryParameter] bool $reset = false): JsonResponse
    {
        $celebrity = $this->find($id);
        if (null === $celebrity->getTmdbId() && null === $celebrity->getWikidataId()) {
            return $this->error('Cette fiche n’est liée à aucune source : renseignez un identifiant TMDB ou Wikidata.', Response::HTTP_CONFLICT);
        }
        if (!$this->consume($user, 10)) {
            return $this->error('Trop de requêtes : réessayez dans quelques secondes.', Response::HTTP_TOO_MANY_REQUESTS);
        }
        if ($reset) {
            $celebrity->unlock(Celebrity::EDITABLE);
        }
        $this->importer->refresh($celebrity, $user);

        return $this->json($this->detail($celebrity));
    }

    #[Route('/{id}', name: 'delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted(self::PERMISSION_EDIT)]
    public function delete(string $id): Response
    {
        $celebrity = $this->find($id);
        $this->gallery->removeAll($celebrity);
        $this->em->remove($celebrity);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Filmographie, avec les fiches Médias correspondantes quand le plugin est actif et le droit accordé. */
    #[Route('/{id}/credits', name: 'credits', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    public function credits(string $id): JsonResponse
    {
        $celebrity = $this->find($id);
        /** @var list<CelebrityCredit> $credits */
        $credits = $this->em->getRepository(CelebrityCredit::class)->findBy(['celebrity' => $celebrity]);
        usort($credits, static fn (CelebrityCredit $a, CelebrityCredit $b): int => [null === $b->getDate(), $b->getDate() ?? ''] <=> [null === $a->getDate(), $a->getDate() ?? '']);

        $links = [];
        if (null !== $this->media && $this->isGranted('imperium.media.view')) {
            $works = [];
            foreach ($credits as $credit) {
                if (null !== $credit->getTmdbId()) {
                    $works[] = [$credit->getKind(), $credit->getTmdbId()];
                }
            }
            $links = $this->media->lookup($works);
            foreach ($credits as $credit) {
                if (null !== $credit->getMediaId()) {
                    $found = $this->media->get($credit->getMediaId()->toRfc4122());
                    if (null !== $found) {
                        $links['media:'.$credit->getMediaId()->toRfc4122()] = $found;
                    }
                }
            }
        }

        return $this->json(array_map(static fn (CelebrityCredit $c): array => [
            'id' => $c->getId()->toRfc4122(),
            'source' => $c->getSource(),
            'kind' => $c->getKind(),
            'title' => $c->getTitle(),
            'tmdbId' => $c->getTmdbId(),
            'date' => $c->getDate(),
            'roles' => $c->getRoles(),
            'posterPath' => $c->getPosterPath(),
            'vote' => $c->getVote(),
            'votes' => $c->getVotes(),
            'media' => null !== $c->getMediaId() ? ($links['media:'.$c->getMediaId()->toRfc4122()] ?? null) : ($links[$c->getKind().':'.$c->getTmdbId()] ?? null),
        ], $credits));
    }

    /**
     * Crée la fiche Médias de l'œuvre d'une ligne de la filmographie (droit `imperium.media.edit` seul : la fiche de la
     * célébrité n'est pas modifiée).
     */
    #[Route('/{id}/credits/{creditId}/media', name: 'credit_media', requirements: ['id' => Requirement::UUID_V7, 'creditId' => Requirement::UUID_V7], methods: ['POST'])]
    public function creditToMedia(string $id, string $creditId, #[CurrentUser] User $user): JsonResponse
    {
        if (null === $this->media) {
            return $this->error('Le plugin Médias n’est pas actif.', Response::HTTP_CONFLICT);
        }
        if (!$this->isGranted('imperium.media.edit')) {
            return $this->error('Vous n’avez pas le droit de créer des fiches Médias.', Response::HTTP_FORBIDDEN);
        }
        $credit = $this->credit($this->find($id), $creditId);
        if (null === $credit->getTmdbId()) {
            return $this->error('Cette œuvre n’est pas liée à TMDB.', Response::HTTP_CONFLICT);
        }
        if (!$this->consume($user, 10)) {
            return $this->error('Trop de requêtes : réessayez dans quelques secondes.', Response::HTTP_TOO_MANY_REQUESTS);
        }
        try {
            return $this->json($this->media->import($credit->getKind(), $credit->getTmdbId(), $user), Response::HTTP_CREATED);
        } catch (TmdbException $e) {
            return $this->json(['error' => $this->translator->exception($e, Tmdb::PLUGIN)], self::tmdbStatus($e));
        }
    }

    /** Rattache à la main une fiche Médias (œuvre absente de TMDB, ou non retrouvée). */
    #[Route('/{id}/credits', name: 'credit_add', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted(self::PERMISSION_EDIT)]
    public function addCredit(string $id, #[MapRequestPayload] CreditInput $input): JsonResponse
    {
        if (null === $this->media || !$this->isGranted('imperium.media.view')) {
            return $this->error('Le plugin Médias n’est pas actif.', Response::HTTP_CONFLICT);
        }
        $celebrity = $this->find($id);
        $item = $this->media->get($input->mediaId);
        if (null === $item) {
            return $this->error('Fiche Médias introuvable.', Response::HTTP_NOT_FOUND);
        }
        $mediaId = Uuid::fromString($input->mediaId);
        if (null !== $this->em->getRepository(CelebrityCredit::class)->findOneBy(['celebrity' => $celebrity, 'mediaId' => $mediaId])) {
            return $this->error('Cette œuvre est déjà rattachée.', Response::HTTP_CONFLICT);
        }
        $credit = new CelebrityCredit(
            $celebrity, CelebrityCredit::MANUAL, $item['kind'], $item['title'], $item['tmdbId'], $mediaId,
            null === $item['year'] ? null : (string) $item['year'], Clean::list($input->roles, 4, 120),
        );
        $this->em->persist($credit);
        $this->em->flush();

        return $this->json(['id' => $credit->getId()->toRfc4122()], Response::HTTP_CREATED);
    }

    #[Route('/{id}/credits/{creditId}', name: 'credit_delete', requirements: ['id' => Requirement::UUID_V7, 'creditId' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted(self::PERMISSION_EDIT)]
    public function deleteCredit(string $id, string $creditId): Response
    {
        $credit = $this->credit($this->find($id), $creditId);
        if (CelebrityCredit::MANUAL !== $credit->getSource()) {
            return $this->error('Les œuvres de TMDB sont reprises à chaque actualisation : seuls les rattachements manuels se retirent.', Response::HTTP_CONFLICT);
        }
        $this->em->remove($credit);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    private function find(string $id): Celebrity
    {
        $celebrity = $this->em->find(Celebrity::class, $id);

        return $celebrity instanceof Celebrity ? $celebrity : throw $this->createNotFoundException();
    }

    private function credit(Celebrity $celebrity, string $creditId): CelebrityCredit
    {
        $credit = $this->em->find(CelebrityCredit::class, $creditId);

        return $credit instanceof CelebrityCredit && $credit->getCelebrity()->getId()->equals($celebrity->getId()) ? $credit : throw $this->createNotFoundException();
    }

    private function consume(User $user, int $tokens): bool
    {
        return $this->limiter->create((string) $user->getId())->consume($tokens)->isAccepted();
    }

    /** Identifiant TMDB ou Wikidata déjà utilisé par une autre fiche ? */
    private function identifierConflict(CelebrityInput $input, ?Celebrity $self): ?JsonResponse
    {
        foreach (['tmdbId' => $input->tmdbId, 'wikidataId' => $input->wikidataId] as $field => $value) {
            if (null === $value) {
                continue;
            }
            $other = $this->em->getRepository(Celebrity::class)->findOneBy([$field => $value]);
            if ($other instanceof Celebrity && (null === $self || !$other->getId()->equals($self->getId()))) {
                return $this->error('Une autre fiche utilise déjà cet identifiant : « {name} ».', Response::HTTP_CONFLICT, ['name' => $other->getName()]);
            }
        }

        return null;
    }

    public static function url(Celebrity $celebrity): string
    {
        return '/p/imperium.celebrities/'.$celebrity->getId()->toRfc4122();
    }

    public static function portraitUrl(Celebrity $celebrity, string $variant = 'thumb'): ?string
    {
        return null === $celebrity->getPortraitId() ? null : '/api/ext/imperium.celebrities/images/'.$celebrity->getPortraitId()->toRfc4122().'/'.$variant;
    }

    /** @return array<string, mixed> */
    private function summary(Celebrity $c): array
    {
        return [
            'id' => $c->getId()->toRfc4122(),
            'name' => $c->getName(),
            'portraitUrl' => self::portraitUrl($c),
            'department' => $c->getDepartment(),
            'occupations' => \array_slice($c->getOccupations(), 0, 3),
            'birthDate' => $c->getBirthDate(),
            'deathDate' => $c->getDeathDate(),
            'tmdbId' => $c->getTmdbId(),
            'url' => self::url($c),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Celebrity $c): array
    {
        $sources = [];
        foreach ($c->getSources() as $source => $state) {
            $sources[$source] = $state;
        }

        return [
            ...$this->summary($c),
            'portraitFullUrl' => self::portraitUrl($c, 'file'),
            'birthName' => $c->getBirthName(),
            'alsoKnownAs' => $c->getAlsoKnownAs(),
            'biography' => $c->getBiography(),
            'biographySource' => $c->getBiographySource(),
            'birthPlace' => $c->getBirthPlace(),
            'gender' => $c->getGender(),
            'nationalities' => $c->getNationalities(),
            'occupations' => $c->getOccupations(),
            'heightCm' => $c->getHeightCm(),
            'netWorthUsd' => $c->getNetWorthUsd(),
            'website' => $c->getWebsite(),
            'socials' => $c->getSocials(),
            'wikidataId' => $c->getWikidataId(),
            'imdbId' => $c->getImdbId(),
            'wikipediaUrl' => $c->getWikipediaUrl(),
            'commonsCategory' => $c->getCommonsCategory(),
            'lockedFields' => $c->getLockedFields(),
            'sources' => (object) $sources,
            'imageCount' => $this->gallery->count($c),
            'createdAt' => $c->getCreatedAt()->format(\DATE_ATOM),
            'updatedAt' => $c->getUpdatedAt()->format(\DATE_ATOM),
            'syncedAt' => $c->getSyncedAt()?->format(\DATE_ATOM),
        ];
    }

    private static function tmdbStatus(TmdbException $e): int
    {
        return match ($e->kind) {
            TmdbException::NOT_CONFIGURED => Response::HTTP_SERVICE_UNAVAILABLE,
            TmdbException::NOT_FOUND => Response::HTTP_NOT_FOUND,
            TmdbException::RATE_LIMITED => Response::HTTP_TOO_MANY_REQUESTS,
            default => Response::HTTP_BAD_GATEWAY,
        };
    }
}
