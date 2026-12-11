<?php

declare(strict_types=1);

namespace App\Plugin\Package;

use App\Plugin\InvalidPluginException;
use App\Plugin\Marketplace\MarketplaceConfig;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Vérifie la signature Ed25519 (libsodium) d'une version de plugin publiée sur le market.
 *
 * Le market signe la déclaration canonique ci-dessous, qui lie l'empreinte SHA-256 de l'archive
 * à l'identifiant et à la version : impossible de rejouer l'archive signée d'un autre plugin
 * ou d'une autre version. Seules les clés publiques de ICC_PLUGIN_TRUSTED_KEYS sont acceptées, complétées par
 * celles du fichier ICC_PLUGIN_TRUSTED_KEYS_FILE (même format JSON, en Docker le market voisin y publie la sienne) et
 * celles approuvées par un administrateur après un test de connexion au market (MarketplaceConfig).
 */
final readonly class SignatureVerifier
{
    private const string STATEMENT_PREFIX = 'ICC-PLUGIN-V1';

    /** @var array<string, string> keyId → clé publique brute (32 octets) */
    private array $trustedKeys;

    public function __construct(
        #[Autowire('%env(json:ICC_PLUGIN_TRUSTED_KEYS)%')] mixed $trustedKeys,
        #[Autowire('%env(default::ICC_PLUGIN_TRUSTED_KEYS_FILE)%')] ?string $trustedKeysFile = null,
        private ?MarketplaceConfig $config = null,
    ) {
        $declared = \is_array($trustedKeys) ? $trustedKeys : [];
        if (null !== $trustedKeysFile && '' !== $trustedKeysFile && is_file($trustedKeysFile)) {
            $fromFile = json_decode((string) file_get_contents($trustedKeysFile), true);
            if (!\is_array($fromFile)) {
                throw new \InvalidArgumentException('ICC_PLUGIN_TRUSTED_KEYS_FILE : JSON invalide.');
            }
            $declared += $fromFile;
        }
        $keys = [];
        foreach ($declared as $keyId => $publicKey) {
            $raw = \is_string($publicKey) ? base64_decode($publicKey, true) : false;
            if (!\is_string($keyId) || 1 !== preg_match('/^[A-Za-z0-9._-]{1,64}$/', $keyId)
                || false === $raw || \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== \strlen($raw)) {
                throw new \InvalidArgumentException('ICC_PLUGIN_TRUSTED_KEYS : clé publique Ed25519 invalide.');
            }
            $keys[$keyId] = $raw;
        }
        $this->trustedKeys = $keys;
    }

    /**
     * Clé approuvée depuis l'interface (lue à la demande : la base n'est pas requise pour construire le service).
     *
     * @return non-empty-string|null
     */
    private function approvedKey(string $keyId): ?string
    {
        $raw = base64_decode($this->config?->approvedKeys()[$keyId] ?? '', true);

        return \is_string($raw) && '' !== $raw && \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === \strlen($raw) ? $raw : null;
    }

    public static function statement(string $pluginId, string $version, string $sha256): string
    {
        return self::STATEMENT_PREFIX."\n".$pluginId."\n".$version."\n".strtolower($sha256);
    }

    public function verify(string $pluginId, string $version, string $sha256, string $keyId, string $signatureBase64): void
    {
        $publicKey = $this->trustedKeys[$keyId] ?? $this->approvedKey($keyId);
        if (null === $publicKey) {
            throw new InvalidPluginException('Clé de signature "{key}" non approuvée par cette instance.', ['key' => mb_substr($keyId, 0, 64)]);
        }

        $signature = base64_decode($signatureBase64, true);
        if (false === $signature || \SODIUM_CRYPTO_SIGN_BYTES !== \strlen($signature)
            || !sodium_crypto_sign_verify_detached($signature, self::statement($pluginId, $version, $sha256), $publicKey)) {
            throw new InvalidPluginException('Signature du paquet invalide.');
        }
    }
}
