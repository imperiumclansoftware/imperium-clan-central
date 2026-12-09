<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PluginOperationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Demande d'installation, de mise à jour, d'activation… traitée en arrière-plan par le worker Messenger. */
#[ORM\Entity(repositoryClass: PluginOperationRepository::class)]
#[ORM\Index(columns: ['plugin_id', 'status'])]
class PluginOperation
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 16, enumType: PluginOperationStatus::class)]
    private PluginOperationStatus $status = PluginOperationStatus::Pending;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $resultVersion = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    /** @var array<string, string|int|float> paramètres du message d'erreur (traduit à l'affichage) */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $errorParameters = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    public function __construct(
        #[ORM\Column(length: 16, enumType: PluginOperationType::class)]
        private PluginOperationType $type,
        #[ORM\Column(length: 64)]
        private string $pluginId,
        #[ORM\Column(length: 32, nullable: true)]
        private ?string $targetVersion,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?User $requestedBy,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function start(): void
    {
        $this->status = PluginOperationStatus::Running;
    }

    public function succeed(?string $version): void
    {
        $this->status = PluginOperationStatus::Succeeded;
        $this->resultVersion = $version;
        $this->finishedAt = new \DateTimeImmutable();
    }

    /**
     * @param string                          $error      texte source (français) destiné à l'administrateur, sans secret ni trace
     * @param array<string, string|int|float> $parameters
     */
    public function fail(string $error, array $parameters = []): void
    {
        $this->status = PluginOperationStatus::Failed;
        $this->error = mb_substr($error, 0, 2000);
        $this->errorParameters = [] === $parameters ? null : $parameters;
        $this->finishedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getType(): PluginOperationType
    {
        return $this->type;
    }

    public function getPluginId(): string
    {
        return $this->pluginId;
    }

    public function getTargetVersion(): ?string
    {
        return $this->targetVersion;
    }

    public function getRequestedBy(): ?User
    {
        return $this->requestedBy;
    }

    public function getStatus(): PluginOperationStatus
    {
        return $this->status;
    }

    public function getResultVersion(): ?string
    {
        return $this->resultVersion;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    /** @return array<string, string|int|float> */
    public function getErrorParameters(): array
    {
        return $this->errorParameters ?? [];
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }
}
