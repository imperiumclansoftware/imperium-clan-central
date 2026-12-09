<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Envoi de traductions à la modération du market (suivi de son état). */
#[ORM\Entity]
#[ORM\Table(name: 'plugin_imperium_i18n_contribution')]
class Contribution
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 16)]
    private string $status;

    #[ORM\Column(length: 500)]
    private string $reason = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $checkedAt = null;

    public function __construct(
        #[ORM\Column(length: 36, unique: true)] private string $marketId,
        #[ORM\Column(length: 64)] private string $domain,
        #[ORM\Column(length: 16)] private string $locale,
        #[ORM\Column] private int $count,
        string $status,
        #[ORM\Column(length: 180, nullable: true)] private ?string $submittedBy,
    ) {
        $this->id = Uuid::v7();
        $this->status = $status;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function refresh(string $status, string $reason): void
    {
        $this->status = $status;
        $this->reason = mb_substr($reason, 0, 500);
        $this->checkedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getMarketId(): string
    {
        return $this->marketId;
    }

    public function getDomain(): string
    {
        return $this->domain;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getCount(): int
    {
        return $this->count;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCheckedAt(): ?\DateTimeImmutable
    {
        return $this->checkedAt;
    }

    public function getSubmittedBy(): ?string
    {
        return $this->submittedBy;
    }

    public function isPending(): bool
    {
        return 'pending' === $this->status;
    }
}
