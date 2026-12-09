<?php

declare(strict_types=1);

namespace App\Entity;

use App\Settings\Themes;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Configuration générale du site (une seule ligne). */
#[ORM\Entity]
class SiteSettings
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 80)]
    private string $siteName = 'Imperium Clan Central';

    #[ORM\Column(length: 32)]
    private string $defaultTheme = 'imperium-dark';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $availableThemes = ['imperium-dark', 'light', 'dark'];

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @param list<string> $availableThemes thèmes valides ; le thème par défaut en fait toujours partie */
    public function update(string $siteName, string $defaultTheme, array $availableThemes): void
    {
        \assert(Themes::exists($defaultTheme));
        $this->siteName = $siteName;
        $this->defaultTheme = $defaultTheme;
        $themes = array_values(array_unique(array_filter([$defaultTheme, ...$availableThemes], Themes::exists(...))));
        $this->availableThemes = $themes;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getSiteName(): string
    {
        return $this->siteName;
    }

    public function getDefaultTheme(): string
    {
        return $this->defaultTheme;
    }

    /** @return list<string> */
    public function getAvailableThemes(): array
    {
        return $this->availableThemes;
    }

    public function isThemeAvailable(string $theme): bool
    {
        return \in_array($theme, $this->availableThemes, true);
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
