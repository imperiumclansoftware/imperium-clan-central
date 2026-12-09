<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Traduction d'une chaîne propre à cette instance. Elle prime sur celle livrée dans le paquet (i18n/<langue>.json).
 * Le texte source (clé) est indexé par son empreinte SHA-256 : il peut dépasser la taille d'un index.
 */
#[ORM\Entity]
#[ORM\Table(name: 'plugin_imperium_i18n_translation')]
#[ORM\UniqueConstraint(name: 'plugin_imperium_i18n_translation_key', columns: ['domain', 'locale', 'source_hash'])]
class Translation
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 64)]
    private string $sourceHash;

    #[ORM\Column(type: Types::TEXT)]
    private string $translation;

    #[ORM\Column(length: 16, enumType: TranslationOrigin::class)]
    private TranslationOrigin $origin;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $updatedBy;

    public function __construct(
        #[ORM\Column(length: 64)] private string $domain,
        #[ORM\Column(length: 16)] private string $locale,
        #[ORM\Column(type: Types::TEXT)] private string $source,
        string $translation,
        TranslationOrigin $origin,
        ?string $updatedBy,
    ) {
        $this->id = Uuid::v7();
        $this->sourceHash = self::hash($source);
        $this->change($translation, $origin, $updatedBy);
    }

    public static function hash(string $source): string
    {
        return hash('sha256', $source);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSourceHash(): string
    {
        return $this->sourceHash;
    }

    public function change(string $translation, TranslationOrigin $origin, ?string $updatedBy): void
    {
        $this->translation = $translation;
        $this->origin = $origin;
        $this->updatedBy = $updatedBy;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getDomain(): string
    {
        return $this->domain;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getTranslation(): string
    {
        return $this->translation;
    }

    public function getOrigin(): TranslationOrigin
    {
        return $this->origin;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getUpdatedBy(): ?string
    {
        return $this->updatedBy;
    }
}
