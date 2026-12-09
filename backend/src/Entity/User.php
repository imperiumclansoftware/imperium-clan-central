<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** @var Collection<int, Role> */
    #[ORM\ManyToMany(targetEntity: Role::class)]
    #[ORM\JoinTable(name: 'app_user_role')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    private Collection $accessRoles;

    #[ORM\Column(nullable: true)]
    private ?string $password = null;

    #[ORM\Column(length: 80)]
    private string $displayName = '';

    /** Compte désactivé : connexion refusée (App\Security\UserChecker), données conservées. */
    #[ORM\Column]
    private bool $enabled = true;

    /** Thème choisi par l'utilisateur parmi ceux autorisés ; null = thème par défaut du site. */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $theme = null;

    /** Langue choisie par l'utilisateur ; null = langue du navigateur ou du site. */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $locale = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    public function __construct(
        #[ORM\Column(length: 180, unique: true)]
        private string $email,
    ) {
        // UUID v7 : ordonné dans le temps, bon pour les index. Ce n'est PAS un contrôle d'accès.
        $this->id = Uuid::v7();
        $this->accessRoles = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        \assert('' !== $this->email);

        return $this->email;
    }

    /**
     * Rôles Symfony : ROLE_USER pour tous, ROLE_ADMIN pour les détenteurs d'un rôle « tous les droits ».
     * Les autorisations fines passent par les droits (App\Security\PermissionVoter), pas par ces rôles.
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        foreach ($this->accessRoles as $role) {
            if ($role->hasAllPermissions()) {
                return ['ROLE_USER', 'ROLE_ADMIN'];
            }
        }

        return ['ROLE_USER'];
    }

    /** @return list<Role> */
    public function getAccessRoles(): array
    {
        return array_values($this->accessRoles->toArray());
    }

    /** @param iterable<Role> $roles */
    public function setAccessRoles(iterable $roles): void
    {
        $this->accessRoles->clear();
        foreach ($roles as $role) {
            $this->accessRoles->add($role);
        }
    }

    public function addAccessRole(Role $role): void
    {
        if (!$this->accessRoles->contains($role)) {
            $this->accessRoles->add($role);
        }
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    /** Reçoit TOUJOURS un hash produit par UserPasswordHasherInterface, jamais un mot de passe en clair. */
    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    public function getDisplayName(): string
    {
        return '' !== $this->displayName ? $this->displayName : $this->email;
    }

    public function setDisplayName(string $displayName): void
    {
        $this->displayName = $displayName;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getTheme(): ?string
    {
        return $this->theme;
    }

    public function setTheme(?string $theme): void
    {
        $this->theme = $theme;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): void
    {
        $this->locale = $locale;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function markLoggedIn(): void
    {
        $this->lastLoginAt = new \DateTimeImmutable();
    }
}
