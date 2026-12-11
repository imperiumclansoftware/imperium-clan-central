<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugin;

use App\Plugin\Marketplace\MarketplaceClient;
use App\Plugin\Marketplace\MarketplaceException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Partage des traductions via le market : réponses revalidées, jeton d'instance exigé pour l'envoi. */
final class MarketplaceTranslationsTest extends TestCase
{
    private const array JSON = ['response_headers' => ['content-type' => 'application/json']];

    public function testPackEntriesAreFiltered(): void
    {
        $client = $this->client([new MockResponse(json_encode([
            'domain' => 'imperium.logs',
            'locale' => 'de',
            'version' => 3,
            'entries' => ['Journaux' => 'Protokolle', 'vide' => '', 'nombre' => 12, 'Erreur' => ['x']],
        ], \JSON_THROW_ON_ERROR), self::JSON)]);

        self::assertSame(['version' => 3, 'entries' => ['Journaux' => 'Protokolle']], $client->translationPack('imperium.logs', 'de'));
    }

    public function testPackForAnotherDomainIsRejected(): void
    {
        $client = $this->client([new MockResponse(json_encode(['domain' => 'core', 'locale' => 'de', 'version' => 1, 'entries' => []], \JSON_THROW_ON_ERROR), self::JSON)]);

        $this->expectException(MarketplaceException::class);
        $client->translationPack('imperium.logs', 'de');
    }

    public function testInvalidLocaleIsRejectedBeforeAnyRequest(): void
    {
        $client = $this->client([]);

        $this->expectException(MarketplaceException::class);
        $client->translationPack('core', '../de');
    }

    public function testSubmitRequiresInstanceToken(): void
    {
        $client = $this->client([], token: null);

        $this->expectException(MarketplaceException::class);
        $this->expectExceptionMessage('ICC_MARKETPLACE_TOKEN');
        $client->submitTranslations('core', 'de', ['Annuler' => 'Abbrechen']);
    }

    public function testSubmitSendsBearerTokenAndReturnsPendingContribution(): void
    {
        /** @var array{method: string, url: string, headers: list<string>, body: string} $sent */
        $sent = ['method' => '', 'url' => '', 'headers' => [], 'body' => ''];
        $client = $this->client([function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $headers = \is_array($options['headers'] ?? null) ? array_values(array_filter($options['headers'], \is_string(...))) : [];
            $sent = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => \is_string($options['body'] ?? null) ? $options['body'] : ''];

            return new MockResponse(json_encode(['id' => '019ad3a0-0000-7000-8000-000000000001', 'status' => 'pending'], \JSON_THROW_ON_ERROR), ['http_code' => 202] + self::JSON);
        }]);

        $result = $client->submitTranslations('core', 'de', ['Annuler' => 'Abbrechen']);

        self::assertSame(['id' => '019ad3a0-0000-7000-8000-000000000001', 'status' => 'pending'], $result);
        self::assertSame('POST', $sent['method']);
        self::assertStringEndsWith('/api/v1/translations/contributions', $sent['url']);
        self::assertContains('Authorization: Bearer instance-token', $sent['headers']);
        self::assertSame(['domain' => 'core', 'locale' => 'de', 'entries' => ['Annuler' => 'Abbrechen']], json_decode($sent['body'], true));
    }

    public function testUnknownContributionStatusIsRejected(): void
    {
        $client = $this->client([new MockResponse(json_encode(['id' => '019ad3a0-0000-7000-8000-000000000001', 'status' => 'published'], \JSON_THROW_ON_ERROR), self::JSON)]);

        $this->expectException(MarketplaceException::class);
        $client->contribution('019ad3a0-0000-7000-8000-000000000001');
    }

    /** @param list<MockResponse|callable> $responses */
    private function client(array $responses, ?string $token = 'instance-token'): MarketplaceClient
    {
        return new MarketplaceClient(new MockHttpClient($responses, 'http://market.test'), $this->marketConfig(), $token);
    }

    private function marketConfig(): \App\Plugin\Marketplace\MarketplaceConfig
    {
        return new \App\Plugin\Marketplace\MarketplaceConfig(new \App\Settings\SettingsStore($this->createStub(\Doctrine\ORM\EntityManagerInterface::class)), 'http://market.test');
    }
}
