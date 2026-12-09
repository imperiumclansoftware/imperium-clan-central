<?php

declare(strict_types=1);

namespace Plugin\Imperium\Logs\Logging;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Monolog\Formatter\NormalizerFormatter;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Plugin\Imperium\Logs\Entity\LogSettings;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Enregistre les journaux en base (table plugin_imperium_logs_entry), selon les réglages de l'administration.
 *
 * - Les processeurs Monolog du cœur s'appliquent avant : mots de passe, jetons et cookies sont déjà masqués.
 * - La connexion est obtenue paresseusement (closure) : Doctrine dépend du logger, l'inverse créerait un cycle.
 * - Écriture en DBAL, hors unité de travail de l'ORM ; jamais de réentrance ; une erreur d'écriture est
 *   ignorée (la journalisation ne doit jamais faire échouer une requête).
 * - Purge des entrées expirées au plus une fois par heure.
 */
final class DatabaseLogHandler extends AbstractProcessingHandler
{
    public const string TABLE = 'plugin_imperium_logs_entry';
    public const string SETTINGS_TABLE = 'plugin_imperium_logs_settings';
    private const int SETTINGS_TTL = 60;
    private const int MAX_MESSAGE = 2000;
    private const int MAX_CONTEXT = 32768;

    private bool $writing = false;
    /** @var array{min: int, retention: int, excluded: list<string>, quiet: list<string>, lastPurge: ?int}|null */
    private ?array $settings = null;
    private int $settingsLoadedAt = 0;
    private readonly NormalizerFormatter $normalizer;

    /** @param \Closure(): Connection $connection */
    public function __construct(
        #[AutowireServiceClosure('doctrine.dbal.default_connection')] private readonly \Closure $connection,
        private readonly RequestStack $requests,
        private readonly TokenStorageInterface $tokens,
    ) {
        parent::__construct(Level::Debug);
        $this->normalizer = (new NormalizerFormatter(\DATE_ATOM))->setMaxNormalizeDepth(5)->setMaxNormalizeItemCount(50);
    }

    protected function write(LogRecord $record): void
    {
        if ($this->writing) {
            return;
        }
        $this->writing = true;
        try {
            $settings = $this->settings();
            $minimum = \in_array($record->channel, $settings['quiet'], true) ? max($settings['min'], Level::Warning->value) : $settings['min'];
            if ($record->level->value < $minimum || \in_array($record->channel, $settings['excluded'], true)) {
                return;
            }

            $request = $this->requests->getMainRequest();
            $this->db()->insert(self::TABLE, [
                'id' => Uuid::v7(),
                'created_at' => $record->datetime,
                'level' => $record->level->value,
                'level_name' => strtolower($record->level->getName()),
                'channel' => mb_substr($record->channel, 0, 64),
                'message' => mb_substr($record->message, 0, self::MAX_MESSAGE),
                'context' => $this->context($record),
                'request_method' => $request?->getMethod(),
                // Chemin sans chaîne de requête : elle peut contenir des jetons.
                'request_path' => null === $request ? null : mb_substr($request->getPathInfo(), 0, 255),
                'user_identifier' => $this->user(),
            ], [
                'id' => UuidType::NAME,
                'created_at' => Types::DATETIME_IMMUTABLE,
                'level' => ParameterType::INTEGER,
            ]);

            $this->purgeIfDue($settings);
        } catch (\Throwable) {
            // Base indisponible, table absente pendant une installation… : on n'empêche jamais la requête d'aboutir.
        } finally {
            $this->writing = false;
        }
    }

    private function context(LogRecord $record): ?string
    {
        $context = $record->context;
        if ([] !== $record->extra) {
            $context['extra'] = $record->extra;
        }
        if ([] === $context) {
            return null;
        }

        $json = json_encode($this->normalizer->normalizeValue($context), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);
        if (false === $json) {
            return null;
        }
        if (\strlen($json) > self::MAX_CONTEXT) {
            return (string) json_encode(['_tronqué' => true, 'aperçu' => mb_strcut($json, 0, self::MAX_CONTEXT - 200)], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE);
        }

        return $json;
    }

    private function user(): ?string
    {
        $identifier = $this->tokens->getToken()?->getUserIdentifier();

        return null === $identifier || '' === $identifier ? null : mb_substr($identifier, 0, 180);
    }

    /** @return array{min: int, retention: int, excluded: list<string>, quiet: list<string>, lastPurge: ?int} */
    private function settings(): array
    {
        if (null !== $this->settings && time() - $this->settingsLoadedAt < self::SETTINGS_TTL) {
            return $this->settings;
        }

        $row = $this->db()->fetchAssociative('SELECT min_level, retention_days, excluded_channels, quiet_channels, last_purge_at FROM '.self::SETTINGS_TABLE.' LIMIT 1');
        $this->settings = false === $row ? [
            'min' => Level::Info->value,
            'retention' => LogSettings::DEFAULT_RETENTION_DAYS,
            'excluded' => ['deprecation'],
            'quiet' => LogSettings::DEFAULT_QUIET_CHANNELS,
            'lastPurge' => null,
        ] : [
            'min' => is_numeric($row['min_level']) ? (int) $row['min_level'] : Level::Info->value,
            'retention' => is_numeric($row['retention_days']) ? (int) $row['retention_days'] : LogSettings::DEFAULT_RETENTION_DAYS,
            'excluded' => self::stringList($row['excluded_channels'], ['deprecation']),
            'quiet' => self::stringList($row['quiet_channels'], LogSettings::DEFAULT_QUIET_CHANNELS),
            'lastPurge' => \is_string($row['last_purge_at']) ? (strtotime($row['last_purge_at']) ?: null) : null,
        ];
        $this->settingsLoadedAt = time();

        return $this->settings;
    }

    /**
     * @param list<string> $default
     *
     * @return list<string>
     */
    private static function stringList(mixed $json, array $default): array
    {
        $decoded = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($decoded) ? array_values(array_filter($decoded, \is_string(...))) : $default;
    }

    /** @param array{min: int, retention: int, excluded: list<string>, quiet: list<string>, lastPurge: ?int} $settings */
    private function purgeIfDue(array $settings): void
    {
        if (null !== $settings['lastPurge'] && time() - $settings['lastPurge'] < 3600) {
            return;
        }
        $now = new \DateTimeImmutable();
        $this->db()->executeStatement(
            'DELETE FROM '.self::TABLE.' WHERE created_at < :limit',
            ['limit' => $now->modify(\sprintf('-%d days', $settings['retention']))],
            ['limit' => Types::DATETIME_IMMUTABLE],
        );
        $this->db()->executeStatement('UPDATE '.self::SETTINGS_TABLE.' SET last_purge_at = :now', ['now' => $now], ['now' => Types::DATETIME_IMMUTABLE]);
        if (null !== $this->settings) {
            $this->settings['lastPurge'] = $now->getTimestamp();
        }
    }

    private function db(): Connection
    {
        return ($this->connection)();
    }
}
