<?php

declare(strict_types=1);

namespace App\I18n;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Source des langues, formats et traductions. Le cœur n'en fournit qu'une version minimale (français seul,
 * NullTranslationProvider) ; le plugin de traduction en fournit une complète (service autoconfiguré, tag ci-dessous).
 *
 * Les chaînes sont identifiées par leur texte source (français) et rangées par domaine :
 * « core » pour le cœur, l'identifiant du plugin sinon.
 */
#[AutoconfigureTag(self::TAG)]
interface TranslationProviderInterface
{
    public const string TAG = 'icc.translation_provider';
    public const string SOURCE_LOCALE = 'fr';

    /** @return list<array{code: string, label: string}> langues proposées (la langue source en fait toujours partie) */
    public function locales(): array;

    public function defaultLocale(): string;

    /** Monnaie par défaut (ISO 4217). */
    public function currency(): string;

    /** @return array<string, array<string, string>> domaine → (texte source → traduction) */
    public function catalogs(string $locale): array;
}
