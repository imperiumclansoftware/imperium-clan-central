<?php

declare(strict_types=1);

namespace App\Plugin\Marketplace;

use App\Settings\SettingsStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Market utilisé par l'instance : ICC_MARKETPLACE_URL si elle est définie (adresse imposée par l'hébergeur), sinon
 * l'adresse enregistrée depuis l'interface (installation ou Administration → Plugins). Les clés approuvées depuis
 * l'interface s'ajoutent à ICC_PLUGIN_TRUSTED_KEYS (App\Plugin\Package\SignatureVerifier).
 */
final readonly class MarketplaceConfig
{
    public function __construct(
        private SettingsStore $settings,
        #[Autowire('%env(default::ICC_MARKETPLACE_URL)%')] private ?string $envUrl = null,
    ) {
    }

    /** Adresse imposée par la configuration du serveur (non modifiable depuis l'interface). */
    public function isLocked(): bool
    {
        return null !== $this->envUrl && '' !== trim($this->envUrl);
    }

    /** Origine du market (schéma://hôte[:port]), null tant qu'aucun market n'est configuré. */
    public function url(): ?string
    {
        if ($this->isLocked()) {
            return rtrim(trim((string) $this->envUrl), '/');
        }
        $url = $this->settings->marketplace()->getUrl();

        return '' === $url ? null : $url;
    }

    /** @return array<string, string> clés approuvées depuis l'interface */
    public function approvedKeys(): array
    {
        return $this->settings->marketplace()->getTrustedKeys();
    }

    /**
     * Adresse saisie → origine du market. Seuls http(s), sans identifiants, chemin, requête ni fragment.
     *
     * @throws MarketplaceException
     */
    public static function normalize(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (false === $parts || !\in_array($scheme, ['https', 'http'], true) || '' === $host || \strlen($url) > 255
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !\in_array($parts['path'] ?? '', ['', '/'], true)
            || 1 !== preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9]([a-z0-9.-]*[a-z0-9])?)$/', $host)) {
            throw new MarketplaceException('Adresse du market invalide : indiquez seulement https://nom-du-market (sans chemin).');
        }

        return $scheme.'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
