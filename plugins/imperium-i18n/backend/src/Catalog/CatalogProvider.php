<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Catalog;

use App\I18n\TranslationProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Fournisseur de traductions du plugin : remplace le fournisseur minimal du cœur.
 * Catalogue d'une langue = traductions livrées dans les paquets, surchargées par celles de l'instance (base).
 * Mis en cache sous une clé qui change avec la révision des réglages et la liste des plugins activés.
 */
final readonly class CatalogProvider implements TranslationProviderInterface
{
    public function __construct(
        private TranslationStore $store,
        private PackageCatalogs $packages,
        private CacheInterface $cache,
    ) {
    }

    public function locales(): array
    {
        $locales = $this->store->settings()->getLocales();
        foreach ($locales as $locale) {
            if (self::SOURCE_LOCALE === $locale['code']) {
                return $locales;
            }
        }

        return [['code' => self::SOURCE_LOCALE, 'label' => 'Français'], ...$locales];
    }

    public function defaultLocale(): string
    {
        return $this->store->settings()->getDefaultLocale();
    }

    public function currency(): string
    {
        return $this->store->settings()->getCurrency();
    }

    public function catalogs(string $locale): array
    {
        if (self::SOURCE_LOCALE === $locale || 1 !== preg_match('/^[a-z]{2,3}(-[A-Z]{2})?$/', $locale)) {
            return [];
        }
        $key = 'imperium_i18n.'.$locale.'.'.$this->store->settings()->getRevision().'.'.$this->packages->fingerprint();

        return $this->cache->get(hash('xxh3', $key), function (ItemInterface $item) use ($locale): array {
            $item->expiresAfter(86400);

            return $this->build($locale);
        });
    }

    /** @return array<string, array<string, string>> */
    private function build(string $locale): array
    {
        $instance = $this->store->catalogs($locale);
        $catalogs = [];
        foreach (array_keys($this->packages->domains()) as $domain) {
            $known = array_flip($this->packages->sources($domain));
            $overrides = array_intersect_key($instance[$domain] ?? [], $known);
            $catalog = $overrides + $this->packages->packaged($domain, $locale);
            if ([] !== $catalog) {
                $catalogs[$domain] = $catalog;
            }
        }

        return $catalogs;
    }
}
