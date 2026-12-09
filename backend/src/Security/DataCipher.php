<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Chiffrement des secrets stockés en base (mot de passe SMTP…) : XChaCha20-Poly1305 (libsodium).
 * Clé : ICC_DATA_KEY, 32 octets en base64 (coffre Symfony ou variable d'environnement, jamais dans Git).
 * Format stocké : "v1:" + base64(nonce ‖ texte chiffré). Le contexte (AD) lie le secret à son usage.
 */
final readonly class DataCipher
{
    private const string PREFIX = 'v1:';

    public function __construct(
        #[Autowire('%env(default::ICC_DATA_KEY)%')] private ?string $key,
    ) {
    }

    public function encrypt(string $plaintext, string $context): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return self::PREFIX.base64_encode($nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $context, $nonce, $this->key()));
    }

    public function decrypt(string $stored, string $context): string
    {
        $raw = str_starts_with($stored, self::PREFIX) ? base64_decode(substr($stored, \strlen(self::PREFIX)), true) : false;
        $nonceSize = \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if (false === $raw || \strlen($raw) <= $nonceSize) {
            throw new \RuntimeException('Secret chiffré illisible.');
        }
        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $nonceSize), $context, substr($raw, 0, $nonceSize), $this->key());
        if (false === $plaintext) {
            throw new \RuntimeException('Secret chiffré illisible (clé ICC_DATA_KEY modifiée ?).');
        }

        return $plaintext;
    }

    public function isConfigured(): bool
    {
        $raw = base64_decode((string) $this->key, true);

        return false !== $raw && \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES === \strlen($raw);
    }

    /** @return non-empty-string */
    private function key(): string
    {
        $raw = base64_decode((string) $this->key, true);
        if (false === $raw || \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES !== \strlen($raw)) {
            throw new \RuntimeException('ICC_DATA_KEY absente ou invalide (32 octets en base64 : php -r "echo base64_encode(random_bytes(32));").');
        }

        return $raw;
    }
}
