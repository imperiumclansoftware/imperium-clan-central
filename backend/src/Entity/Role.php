<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RoleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Rôle attribué aux utilisateurs : un ensemble de droits. Le rôle système « Administrateur »
 * a tous les droits (y compris ceux des plugins installés plus tard) et ne peut être ni modifié ni supprimé.
 */
#[ORM\Entity(repositoryClass: RoleRepository::class)]
#[ORM\Table(name: 'app_role')]
class Role
{
    public const string ADMIN = 'admin';
    /** Rôle « Utilisateur », attribué aux nouveaux comptes (code historique « member »). */
    public const string MEMBER = 'member';
    public const string REFERENT = 'referent';
    public const string CORE = 'core';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** @var Collection<int, Permission> */
    #[ORM\ManyToMany(targetEntity: Permission::class)]
    #[ORM\JoinTable(name: 'app_role_permission')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    private Collection $permissions;

    public function __construct(
        #[ORM\Column(length: 140, unique: true)]
        private string $code,
        #[ORM\Column(length: 80)]
        private string $name,
        #[ORM\Column(length: 300)]
        private string $description = '',
        #[ORM\Column]
        private bool $system = false,
        #[ORM\Column]
        private bool $allPermissions = false,
        /** « core », ou l'identifiant du plugin qui le fournit (retiré à sa désinstallation, non modifiable). */
        #[ORM\Column(length: 64, options: ['default' => 'core'])]
        private string $source = self::CORE,
    ) {
        $this->id = Uuid::v7();
        $this->permissions = new ArrayCollection();
    }

    /** @param iterable<Permission> $permissions */
    public function update(string $name, string $description, iterable $permissions): void
    {
        $this->name = $name;
        $this->description = $description;
        $this->permissions->clear();
        foreach ($permissions as $permission) {
            $this->permissions->add($permission);
        }
    }

    public function removePermission(Permission $permission): void
    {
        $this->permissions->removeElement($permission);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function isProvidedByPlugin(): bool
    {
        return self::CORE !== $this->source;
    }

    public function isSystem(): bool
    {
        return $this->system;
    }

    public function hasAllPermissions(): bool
    {
        return $this->allPermissions;
    }

    /** @return list<Permission> */
    public function getPermissions(): array
    {
        return array_values($this->permissions->toArray());
    }
}
