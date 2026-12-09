<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PermissionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Droit élémentaire, vérifié par App\Security\PermissionVoter (#[IsGranted('core.users.manage')]).
 * Source : « core » pour le cœur, sinon l'identifiant du plugin qui l'a déclaré (retiré à sa désinstallation).
 */
#[ORM\Entity(repositoryClass: PermissionRepository::class)]
class Permission
{
    public const string CODE_PATTERN = '/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9_-]*)+$/';
    public const string CORE = 'core';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    public function __construct(
        #[ORM\Column(length: 140, unique: true)]
        private string $code,
        #[ORM\Column(length: 120)]
        private string $label,
        #[ORM\Column(length: 300)]
        private string $description,
        #[ORM\Column(length: 64)]
        private string $source,
    ) {
        $this->id = Uuid::v7();
    }

    public function describe(string $label, string $description): void
    {
        $this->label = $label;
        $this->description = $description;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getSource(): string
    {
        return $this->source;
    }
}
