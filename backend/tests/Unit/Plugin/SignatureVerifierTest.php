<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugin;

use App\Plugin\InvalidPluginException;
use App\Plugin\Package\SignatureVerifier;
use PHPUnit\Framework\TestCase;

final class SignatureVerifierTest extends TestCase
{
    /** @var non-empty-string */
    private string $secretKey;
    private SignatureVerifier $verifier;
    private string $sha;

    protected function setUp(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        $this->verifier = new SignatureVerifier(['market-1' => base64_encode(sodium_crypto_sign_publickey($pair))]);
        $this->sha = hash('sha256', 'archive');
    }

    public function testAcceptsValidSignature(): void
    {
        $this->verifier->verify('imperium.hello', '1.0.0', $this->sha, 'market-1', $this->sign('imperium.hello', '1.0.0', $this->sha));
        $this->addToAssertionCount(1);
    }

    public function testRejectsSignatureReplayedOnAnotherVersion(): void
    {
        $this->expectException(InvalidPluginException::class);
        $this->verifier->verify('imperium.hello', '2.0.0', $this->sha, 'market-1', $this->sign('imperium.hello', '1.0.0', $this->sha));
    }

    public function testRejectsSignatureReplayedOnAnotherPlugin(): void
    {
        $this->expectException(InvalidPluginException::class);
        $this->verifier->verify('evil.plugin', '1.0.0', $this->sha, 'market-1', $this->sign('imperium.hello', '1.0.0', $this->sha));
    }

    public function testRejectsTamperedArchive(): void
    {
        $this->expectException(InvalidPluginException::class);
        $this->verifier->verify('imperium.hello', '1.0.0', hash('sha256', 'autre'), 'market-1', $this->sign('imperium.hello', '1.0.0', $this->sha));
    }

    public function testRejectsUnknownKey(): void
    {
        $this->expectException(InvalidPluginException::class);
        $this->verifier->verify('imperium.hello', '1.0.0', $this->sha, 'inconnue', $this->sign('imperium.hello', '1.0.0', $this->sha));
    }

    public function testRejectsInvalidTrustedKeyConfiguration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SignatureVerifier(['k' => base64_encode('trop court')]);
    }

    public function testAlsoTrustsTheKeysOfTheNeighbouringMarketFile(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $file = tempnam(sys_get_temp_dir(), 'icc-keys');
        file_put_contents($file, json_encode(['market-2' => base64_encode(sodium_crypto_sign_publickey($pair))]));
        try {
            $verifier = new SignatureVerifier([], $file);
            $signature = base64_encode(sodium_crypto_sign_detached(SignatureVerifier::statement('imperium.hello', '1.0.0', $this->sha), sodium_crypto_sign_secretkey($pair)));
            $verifier->verify('imperium.hello', '1.0.0', $this->sha, 'market-2', $signature);
            $this->addToAssertionCount(1);
            // Fichier absent (market pas encore démarré) : aucune clé, pas d'erreur.
            new SignatureVerifier([], $file.'-absent');
        } finally {
            unlink($file);
        }
    }

    private function sign(string $id, string $version, string $sha): string
    {
        return base64_encode(sodium_crypto_sign_detached(SignatureVerifier::statement($id, $version, $sha), $this->secretKey));
    }
}
