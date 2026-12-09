<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Disposition du tableau de bord de l'accueil (format UiDashboardLayout de l'uikit, validé par LayoutValidator).
 * Propriétaire null : disposition par défaut du site, définie par un administrateur.
 */
#[ORM\Entity]
#[ORM\Table(name: 'dashboard_layout')]
class DashboardLayout
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** @var array{version: int, columns: int, items: list<array<string, mixed>>} */
    #[ORM\Column(type: Types::JSON)]
    private array $layout;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @param array{version: int, columns: int, items: list<array<string, mixed>>} $layout */
    public function __construct(
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: true, unique: true, onDelete: 'CASCADE')]
        private ?User $owner,
        array $layout,
    ) {
        $this->id = Uuid::v7();
        $this->change($layout);
    }

    /** @param array{version: int, columns: int, items: list<array<string, mixed>>} $layout */
    public function change(array $layout): void
    {
        $this->layout = $layout;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    /** @return array{version: int, columns: int, items: list<array<string, mixed>>} */
    public function getLayout(): array
    {
        return $this->layout;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
