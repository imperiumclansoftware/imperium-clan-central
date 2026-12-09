<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MenuItemRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Entrée de menu configurable : position (haut, gauche, droite, pied), ordre, droit requis. */
#[ORM\Entity(repositoryClass: MenuItemRepository::class)]
#[ORM\Index(columns: ['position', 'sort_order'])]
class MenuItem
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column]
    private int $sortOrder = 0;

    #[ORM\Column]
    private bool $enabled = true;

    public function __construct(
        #[ORM\Column(length: 8, enumType: MenuPosition::class)]
        private MenuPosition $position,
        #[ORM\Column(length: 60)]
        private string $label,
        #[ORM\Column(length: 8, enumType: MenuItemKind::class)]
        private MenuItemKind $kind,
        /** page : chemin du cœur ; plugin : "{id}" ou "{id}/{chemin}" ; url : adresse https */
        #[ORM\Column(length: 300)]
        private string $target,
        #[ORM\Column(length: 40, nullable: true)]
        private ?string $icon = null,
        /** Droit requis pour voir l'entrée (en plus de celui de la page) */
        #[ORM\Column(length: 140, nullable: true)]
        private ?string $permission = null,
        /** « core », « custom » ou l'identifiant du plugin qui l'a créée (retirée à sa désinstallation) */
        #[ORM\Column(length: 64)]
        private string $source = 'custom',
    ) {
        $this->id = Uuid::v7();
    }

    public function update(MenuPosition $position, string $label, MenuItemKind $kind, string $target, ?string $icon, ?string $permission, bool $enabled): void
    {
        $this->position = $position;
        $this->label = $label;
        $this->kind = $kind;
        $this->target = $target;
        $this->icon = $icon;
        $this->permission = $permission;
        $this->enabled = $enabled;
    }

    public function place(MenuPosition $position, int $sortOrder): void
    {
        $this->position = $position;
        $this->sortOrder = $sortOrder;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPosition(): MenuPosition
    {
        return $this->position;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getKind(): MenuItemKind
    {
        return $this->kind;
    }

    public function getTarget(): string
    {
        return $this->target;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function getPermission(): ?string
    {
        return $this->permission;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }
}
