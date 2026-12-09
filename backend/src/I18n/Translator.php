<?php

declare(strict_types=1);

namespace App\I18n;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Traduit les messages destinés aux utilisateurs (réponses de l'API).
 * Clé = texte source français ; paramètres nommés {nom}. Sans traduction, le texte source est rendu.
 */
final class Translator
{
    /** @var array<string, array<string, array<string, string>>> locale → catalogues (cache de requête) */
    private array $catalogs = [];

    public function __construct(
        private readonly TranslationProviders $providers,
        private readonly RequestStack $requests,
    ) {
    }

    /** @param array<string, string|int|float> $parameters */
    public function trans(string $source, array $parameters = [], string $domain = 'core', ?string $locale = null): string
    {
        $locale ??= $this->locale();
        if (TranslationProviderInterface::SOURCE_LOCALE !== $locale) {
            $this->catalogs[$locale] ??= $this->providers->provider()->catalogs($locale);
            $translated = $this->catalogs[$locale][$domain][$source] ?? '';
            $source = '' !== $translated ? $translated : $source;
        }

        return self::interpolate($source, $parameters);
    }

    public function exception(TranslatableException $exception, string $domain = 'core'): string
    {
        return $this->trans($exception->sourceMessage(), $exception->messageParameters(), $domain);
    }

    /** Langue de la requête en cours (fixée par LocaleSubscriber). */
    public function locale(): string
    {
        $locale = $this->requests->getCurrentRequest()?->attributes->get(LocaleSubscriber::ATTRIBUTE);

        return \is_string($locale) ? $locale : $this->providers->provider()->defaultLocale();
    }

    /** Marque un texte source comme traduisible là où il n'est pas traduit tout de suite (relevé par l'extraction). */
    public static function mark(string $source): string
    {
        return $source;
    }

    /** @param array<string, string|int|float> $parameters */
    public static function interpolate(string $message, array $parameters): string
    {
        if ([] === $parameters) {
            return $message;
        }
        $replacements = [];
        foreach ($parameters as $name => $value) {
            $replacements['{'.$name.'}'] = (string) $value;
        }

        return strtr($message, $replacements);
    }
}
