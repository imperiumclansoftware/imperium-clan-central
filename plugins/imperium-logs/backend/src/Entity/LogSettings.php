<?php

declare(strict_types=1);

namespace Plugin\Imperium\Logs\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Monolog\Level;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Réglages de la journalisation (une seule ligne). */
#[ORM\Entity]
#[ORM\Table(name: 'plugin_imperium_logs_settings')]
class LogSettings
{
    public const int DEFAULT_RETENTION_DAYS = 30;
    /** @var list<string> */
    public const array DEFAULT_QUIET_CHANNELS = ['request', 'messenger', 'http_client', 'cache', 'php'];

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** Niveau minimal enregistré (valeur Monolog : 100 debug … 600 emergency). */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $minLevel = 200;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $retentionDays = self::DEFAULT_RETENTION_DAYS;

    /** @var list<string> canaux jamais enregistrés */
    #[ORM\Column(type: Types::JSON)]
    private array $excludedChannels = ['deprecation'];

    /** @var list<string> canaux bavards : enregistrés seulement à partir de « warning » */
    #[ORM\Column(type: Types::JSON)]
    private array $quietChannels = self::DEFAULT_QUIET_CHANNELS;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastPurgeAt = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    /**
     * @param list<string> $excludedChannels
     * @param list<string> $quietChannels
     */
    public function update(Level $minLevel, int $retentionDays, array $excludedChannels, array $quietChannels): void
    {
        $this->minLevel = $minLevel->value;
        $this->retentionDays = $retentionDays;
        $this->excludedChannels = array_values(array_unique($excludedChannels));
        $this->quietChannels = array_values(array_unique($quietChannels));
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getMinLevel(): Level
    {
        return Level::tryFrom($this->minLevel) ?? Level::Info;
    }

    /** Niveau Monolog depuis son nom en minuscules (« warning »). */
    public static function levelFromName(string $name): ?Level
    {
        foreach (Level::cases() as $level) {
            if (strtolower($level->getName()) === $name) {
                return $level;
            }
        }

        return null;
    }

    public function markPurged(\DateTimeImmutable $at): void
    {
        $this->lastPurgeAt = $at;
    }

    public function getRetentionDays(): int
    {
        return $this->retentionDays;
    }

    /** @return list<string> */
    public function getExcludedChannels(): array
    {
        return $this->excludedChannels;
    }

    /** @return list<string> */
    public function getQuietChannels(): array
    {
        return $this->quietChannels;
    }

    public function getLastPurgeAt(): ?\DateTimeImmutable
    {
        return $this->lastPurgeAt;
    }
}
