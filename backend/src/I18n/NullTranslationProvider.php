<?php

declare(strict_types=1);

namespace App\I18n;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** Sans plugin de traduction : français seulement, euro, aucune traduction (les textes sources s'affichent). */
#[Exclude]
final class NullTranslationProvider implements TranslationProviderInterface
{
    public function locales(): array
    {
        return [['code' => self::SOURCE_LOCALE, 'label' => 'Français']];
    }

    public function defaultLocale(): string
    {
        return self::SOURCE_LOCALE;
    }

    public function currency(): string
    {
        return 'EUR';
    }

    public function catalogs(string $locale): array
    {
        return [];
    }
}
