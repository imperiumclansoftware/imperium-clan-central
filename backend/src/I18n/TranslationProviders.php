<?php

declare(strict_types=1);

namespace App\I18n;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Fournisseur actif : celui d'un plugin s'il y en a un, sinon la version minimale du cœur. */
final class TranslationProviders
{
    private ?TranslationProviderInterface $provider = null;

    /** @param iterable<TranslationProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator(TranslationProviderInterface::TAG)] private readonly iterable $providers,
    ) {
    }

    public function provider(): TranslationProviderInterface
    {
        if (null === $this->provider) {
            foreach ($this->providers as $provider) {
                $this->provider = $provider;
                break;
            }
            $this->provider ??= new NullTranslationProvider();
        }

        return $this->provider;
    }

    public function isAvailable(string $locale): bool
    {
        foreach ($this->provider()->locales() as $available) {
            if ($available['code'] === $locale) {
                return true;
            }
        }

        return false;
    }
}
