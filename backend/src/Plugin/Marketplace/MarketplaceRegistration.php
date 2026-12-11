<?php

declare(strict_types=1);

namespace App\Plugin\Marketplace;

use App\Settings\SettingsStore;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Choix du market depuis l'interface (installation ou Administration → Plugins) : l'adresse est testée à nouveau
 * côté serveur et seules les clés que le market publie réellement, et que l'administrateur a vues et approuvées,
 * sont enregistrées (jamais une clé arrivée du navigateur seule).
 */
final readonly class MarketplaceRegistration
{
    public function __construct(
        private MarketplaceClient $client,
        private MarketplaceConfig $config,
        private SettingsStore $settings,
        private EntityManagerInterface $em,
    ) {
    }

    /**
     * @param array<mixed> $approvedKeys keyId → clé publique, telles qu'affichées par le test de connexion
     *
     * @throws MarketplaceException
     */
    public function register(string $url, array $approvedKeys): void
    {
        // Adresse imposée par ICC_MARKETPLACE_URL : seules les clés sont approuvées depuis l'interface.
        $probe = $this->client->probe($this->config->isLocked() ? (string) $this->config->url() : $url);
        $keys = [];
        foreach ($approvedKeys as $keyId => $publicKey) {
            if (!\is_string($keyId) || !\is_string($publicKey) || ($probe['keys'][$keyId] ?? null) !== $publicKey) {
                throw new MarketplaceException('La clé de signature a changé depuis le test : relancez le test de connexion.');
            }
            $keys[$keyId] = $publicKey;
        }
        $this->settings->marketplace()->update($this->config->isLocked() ? '' : $probe['url'], $keys);
        $this->em->flush();
    }

    /** @return array{url: ?string, locked: bool, keys: array<string, string>} */
    public function describe(): array
    {
        return ['url' => $this->config->url(), 'locked' => $this->config->isLocked(), 'keys' => $this->config->approvedKeys()];
    }
}
