<?php

declare(strict_types=1);

namespace Plugin\Imperium\Logs\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Monolog\Level;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Entrée de journal. En production, écrite par DatabaseLogHandler en DBAL (hors unité de travail de l'ORM) ;
 * le constructeur sert aux tests et décrit les mêmes colonnes.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'plugin_imperium_logs_entry')]
#[ORM\Index(columns: ['created_at'])]
#[ORM\Index(columns: ['level', 'created_at'])]
#[ORM\Index(columns: ['channel'])]
class LogEntry
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $level;

    #[ORM\Column(length: 16)]
    private string $levelName;

    public function __construct(
        Level $level,
        #[ORM\Column(length: 64)]
        private string $channel,
        #[ORM\Column(type: Types::TEXT)]
        private string $message,
        /** Contexte normalisé (JSON), secrets déjà masqués par le processeur du cœur. */
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $context = null,
        #[ORM\Column(length: 8, nullable: true)]
        private ?string $requestMethod = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $requestPath = null,
        #[ORM\Column(length: 180, nullable: true)]
        private ?string $userIdentifier = null,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->level = $level->value;
        $this->levelName = strtolower($level->getName());
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLevel(): int
    {
        return $this->level;
    }

    public function getLevelName(): string
    {
        return $this->levelName;
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getContext(): ?string
    {
        return $this->context;
    }

    public function getRequestMethod(): ?string
    {
        return $this->requestMethod;
    }

    public function getRequestPath(): ?string
    {
        return $this->requestPath;
    }

    public function getUserIdentifier(): ?string
    {
        return $this->userIdentifier;
    }
}
