<?php

declare(strict_types=1);

namespace Plugin\Imperium\Logs\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Monolog\Level;
use Plugin\Imperium\Logs\Dto\PurgeInput;
use Plugin\Imperium\Logs\Dto\SettingsInput;
use Plugin\Imperium\Logs\Entity\LogEntry;
use Plugin\Imperium\Logs\Entity\LogSettings;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** API du plugin, montée par le cœur sous /api/ext/imperium.logs. */
final class LogController extends AbstractController
{
    private const int MAX_PAGE_SIZE = 100;
    private const array LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
    ) {
    }

    #[Route('/entries', name: 'entries', methods: ['GET'])]
    #[IsGranted('imperium.logs.view')]
    public function entries(
        #[MapQueryParameter] string $level = '',
        #[MapQueryParameter] string $channel = '',
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] string $from = '',
        #[MapQueryParameter] string $to = '',
        #[MapQueryParameter] int $page = 1,
        #[MapQueryParameter] int $size = 50,
    ): JsonResponse {
        $size = max(1, min($size, self::MAX_PAGE_SIZE));
        $page = max(1, min($page, 10000));

        $qb = $this->em->getRepository(LogEntry::class)->createQueryBuilder('e');
        if (\in_array($level, self::LEVELS, true)) {
            $qb->andWhere('e.level >= :level')->setParameter('level', (LogSettings::levelFromName($level) ?? Level::Debug)->value);
        }
        if ('' !== $channel) {
            $qb->andWhere('e.channel = :channel')->setParameter('channel', mb_substr($channel, 0, 64));
        }
        $q = trim(mb_substr($q, 0, 200));
        if ('' !== $q) {
            $qb->andWhere('LOWER(e.message) LIKE :q OR LOWER(e.userIdentifier) LIKE :q OR LOWER(e.requestPath) LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_strtolower($q), '%_\\').'%');
        }
        $fromDate = '' !== $from ? \DateTimeImmutable::createFromFormat(\DATE_ATOM, $from) : false;
        if (false !== $fromDate) {
            $qb->andWhere('e.createdAt >= :from')->setParameter('from', $fromDate);
        }
        $toDate = '' !== $to ? \DateTimeImmutable::createFromFormat(\DATE_ATOM, $to) : false;
        if (false !== $toDate) {
            $qb->andWhere('e.createdAt <= :to')->setParameter('to', $toDate);
        }

        $total = self::int((clone $qb)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult());
        /** @var list<LogEntry> $items */
        $items = $qb->orderBy('e.createdAt', 'DESC')->addOrderBy('e.id', 'DESC')
            ->setFirstResult(($page - 1) * $size)->setMaxResults($size)->getQuery()->getResult();

        return $this->json(['items' => array_map(fn (LogEntry $e): array => $this->output($e, false), $items), 'total' => $total, 'page' => $page]);
    }

    #[Route('/entries/{id}', name: 'entry', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    #[IsGranted('imperium.logs.view')]
    public function entry(string $id): JsonResponse
    {
        $entry = $this->em->find(LogEntry::class, Uuid::fromString($id)) ?? throw $this->createNotFoundException();

        return $this->json($this->output($entry, true));
    }

    /** Canaux présents et synthèse des dernières 24 heures. */
    #[Route('/summary', name: 'summary', methods: ['GET'])]
    #[IsGranted('imperium.logs.view')]
    public function summary(): JsonResponse
    {
        $repository = $this->em->getRepository(LogEntry::class);
        $since = new \DateTimeImmutable('-24 hours');
        $byLevel = $repository->createQueryBuilder('e')
            ->select('e.levelName AS level, COUNT(e.id) AS total')
            ->where('e.createdAt >= :since')->setParameter('since', $since)
            ->groupBy('e.levelName')->getQuery()->getArrayResult();
        $channels = $repository->createQueryBuilder('e')->select('DISTINCT e.channel')->orderBy('e.channel')->setMaxResults(200)->getQuery()->getSingleColumnResult();
        $oldest = $repository->createQueryBuilder('e')->select('MIN(e.createdAt)')->getQuery()->getSingleScalarResult();

        $counts = array_fill_keys(self::LEVELS, 0);
        foreach ($byLevel as $row) {
            if (\is_array($row) && \is_string($row['level'] ?? null) && isset($counts[$row['level']])) {
                $counts[$row['level']] = self::int($row['total'] ?? 0);
            }
        }

        return $this->json([
            'last24h' => $counts,
            'channels' => array_values(array_filter($channels, \is_string(...))),
            'total' => self::int($repository->createQueryBuilder('e')->select('COUNT(e.id)')->getQuery()->getSingleScalarResult()),
            'oldest' => \is_string($oldest) ? (new \DateTimeImmutable($oldest))->format(\DATE_ATOM) : null,
        ]);
    }

    #[Route('/entries', name: 'purge', methods: ['DELETE'])]
    #[IsGranted('imperium.logs.purge')]
    public function purge(#[MapRequestPayload] PurgeInput $input): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()->delete(LogEntry::class, 'e');
        $before = null === $input->before ? null : \DateTimeImmutable::createFromFormat(\DATE_ATOM, $input->before);
        if ($before instanceof \DateTimeImmutable) {
            $qb->where('e.createdAt < :before')->setParameter('before', $before);
        }
        $deleted = self::int($qb->getQuery()->execute());
        $this->audit->notice('Journaux purgés.', ['by' => $this->getUser()?->getUserIdentifier(), 'before' => $input->before, 'deleted' => $deleted]);

        return $this->json(['deleted' => $deleted]);
    }

    #[Route('/settings', name: 'settings', methods: ['GET'])]
    #[IsGranted('imperium.logs.configure')]
    public function settings(): JsonResponse
    {
        return $this->json($this->settingsOutput($this->loadSettings()));
    }

    #[Route('/settings', name: 'settings_update', methods: ['PUT'])]
    #[IsGranted('imperium.logs.configure')]
    public function updateSettings(#[MapRequestPayload] SettingsInput $input): JsonResponse
    {
        $settings = $this->loadSettings();
        $settings->update(LogSettings::levelFromName($input->minLevel) ?? Level::Info, $input->retentionDays, $input->excludedChannels, $input->quietChannels);
        $this->em->flush();
        $this->audit->notice('Réglages de journalisation modifiés.', ['by' => $this->getUser()?->getUserIdentifier(), 'minLevel' => $input->minLevel, 'retentionDays' => $input->retentionDays]);

        return $this->json($this->settingsOutput($settings));
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function loadSettings(): LogSettings
    {
        $settings = $this->em->getRepository(LogSettings::class)->findOneBy([]);
        if (null === $settings) {
            $settings = new LogSettings();
            $this->em->persist($settings);
            $this->em->flush();
        }

        return $settings;
    }

    /** @return array<string, mixed> */
    private function settingsOutput(LogSettings $settings): array
    {
        return [
            'minLevel' => strtolower($settings->getMinLevel()->getName()),
            'retentionDays' => $settings->getRetentionDays(),
            'excludedChannels' => $settings->getExcludedChannels(),
            'quietChannels' => $settings->getQuietChannels(),
            'lastPurgeAt' => $settings->getLastPurgeAt()?->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    private function output(LogEntry $entry, bool $withContext): array
    {
        $output = [
            'id' => (string) $entry->getId(),
            'createdAt' => $entry->getCreatedAt()->format(\DATE_ATOM),
            'level' => $entry->getLevelName(),
            'channel' => $entry->getChannel(),
            'message' => $entry->getMessage(),
            'requestMethod' => $entry->getRequestMethod(),
            'requestPath' => $entry->getRequestPath(),
            'user' => $entry->getUserIdentifier(),
            'hasContext' => null !== $entry->getContext(),
        ];
        if ($withContext) {
            $context = null === $entry->getContext() ? null : json_decode($entry->getContext(), true);
            $output['context'] = \is_array($context) ? $context : null;
        }

        return $output;
    }
}
