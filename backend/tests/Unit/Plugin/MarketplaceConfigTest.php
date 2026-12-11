<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugin;

use App\Entity\MarketplaceSettings;
use App\Plugin\Marketplace\MarketplaceClient;
use App\Plugin\Marketplace\MarketplaceConfig;
use App\Plugin\Marketplace\MarketplaceException;
use App\Plugin\Marketplace\MarketplaceRegistration;
use App\Settings\SettingsStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MarketplaceConfigTest extends TestCase
{
    public function testNormalizesToTheOrigin(): void
    {
        self::assertSame('https://market.example.org', MarketplaceConfig::normalize(' HTTPS://Market.Example.org/ '));
        self::assertSame('http://10.0.0.5:8040', MarketplaceConfig::normalize('http://10.0.0.5:8040'));
    }

    #[DataProvider('invalidUrls')]
    public function testRejectsAnythingButAnOrigin(string $url): void
    {
        $this->expectException(MarketplaceException::class);
        MarketplaceConfig::normalize($url);
    }

    /** @return iterable<array{string}> */
    public static function invalidUrls(): iterable
    {
        yield ['market.example.org'];
        yield ['ftp://market.example.org'];
        yield ['file:///etc/passwd'];
        yield ['https://user:pw@market.example.org'];
        yield ['https://market.example.org/api'];
        yield ['https://market.example.org/?x=1'];
        yield ['https://market.example.org/#f'];
        yield ['https://bad_host'];
    }

    public function testWithoutEnvironmentTheStoredMarketIsUsedAndItsKeysApproved(): void
    {
        $settings = new MarketplaceSettings();
        $store = $this->store($settings);
        $config = new MarketplaceConfig($store, '');
        self::assertFalse($config->isLocked());
        self::assertNull($config->url());

        $key = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
        $client = new MarketplaceClient($this->market($key), $config);
        $registration = new MarketplaceRegistration($client, $config, $store, $this->createStub(EntityManagerInterface::class));
        $registration->register('https://market.example.org/', ['market' => $key]);

        self::assertSame('https://market.example.org', $config->url());
        self::assertSame(['market' => $key], $config->approvedKeys());
    }

    public function testProbeRefusesAServerWithoutSigningKeys(): void
    {
        $config = new MarketplaceConfig($this->store(new MarketplaceSettings()), '');
        $client = new MarketplaceClient(new MockHttpClient([self::json('{"market":"pas une clé"}'), self::json('{"items":[],"page":1,"total":0}')]), $config);

        $this->expectException(MarketplaceException::class);
        $client->probe('https://pas-un-market.example.org');
    }

    public function testWithoutAnyMarketTheCatalogExplainsWhatToDo(): void
    {
        $config = new MarketplaceConfig($this->store(new MarketplaceSettings()), null);

        $this->expectExceptionMessage('Aucun market configuré');
        (new MarketplaceClient(new MockHttpClient([]), $config))->catalog();
    }

    private function market(string $key): MockHttpClient
    {
        return new MockHttpClient(static fn (string $method, string $url): MockResponse => str_contains($url, '/api/v1/keys')
            ? self::json((string) json_encode(['market' => $key]))
            : self::json('{"items":[],"page":1,"total":3}'));
    }

    private static function json(string $body): MockResponse
    {
        return new MockResponse($body, ['response_headers' => ['content-type' => 'application/json']]);
    }

    private function store(MarketplaceSettings $settings): SettingsStore
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($settings);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return new SettingsStore($em);
    }
}
