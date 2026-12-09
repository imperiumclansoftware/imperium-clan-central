<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Langues proposées, langue et monnaie par défaut (une seule ligne). */
#[ORM\Entity]
#[ORM\Table(name: 'plugin_imperium_i18n_settings')]
class I18nSettings
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 16)]
    private string $defaultLocale = 'fr';

    #[ORM\Column(length: 3)]
    private string $currency = 'EUR';

    /** @var list<array{code: string, label: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $locales = [['code' => 'fr', 'label' => 'Français'], ['code' => 'en', 'label' => 'English']];

    /** Incrémentée à chaque changement de réglage ou de traduction : invalide les catalogues en cache. */
    #[ORM\Column]
    private int $revision = 1;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    /** @param list<array{code: string, label: string}> $locales */
    public function update(string $defaultLocale, string $currency, array $locales): void
    {
        $this->defaultLocale = $defaultLocale;
        $this->currency = $currency;
        $this->locales = $locales;
        $this->touch();
    }

    public function touch(): void
    {
        ++$this->revision;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getDefaultLocale(): string
    {
        return $this->defaultLocale;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    /** @return list<array{code: string, label: string}> */
    public function getLocales(): array
    {
        return $this->locales;
    }

    public function getRevision(): int
    {
        return $this->revision;
    }
}
