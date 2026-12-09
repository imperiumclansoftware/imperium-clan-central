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

    private function sign(string $id, string $version, string $sha): string
    {
        return base64_encode(sodium_crypto_sign_detached(SignatureVerifier::statement($id, $version, $sha), $this->secretKey));
    }
}
