<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugin;

use App\Dto\MarketWithdrawal;
use App\Plugin\Marketplace\MarketplaceClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Retraits signalés par le market : plugin entier ou version installée seulement. */
final class MarketplaceStatusTest extends TestCase
{
    public function testWithdrawalsAreReadAndMatchedToInstalledVersion(): void
    {
        $client = new MarketplaceClient(new MockHttpClient([new MockResponse(json_encode(['items' => [
            ['id' => 'imperium.logs', 'disabled' => false, 'reason' => '', 'disabledReleases' => ['1.1.0' => 'Faille XSS', '../x' => 'ignoré']],
            ['id' => 'imperium.hello', 'disabled' => true, 'reason' => 'Abandonné par son éditeur', 'disabledReleases' => []],
            ['id' => 'autre.plugin', 'disabled' => true, 'reason' => 'non demandé'],
        ]], \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']])], 'http://market.test'), $this->marketConfig());

        $status = $client->status(['imperium.logs', 'imperium.hello']);

        self::assertSame(['imperium.logs', 'imperium.hello'], array_keys($status));
        self::assertSame(['1.1.0' => 'Faille XSS'], $status['imperium.logs']['disabledReleases']);
        self::assertEquals(new MarketWithdrawal('version', 'Faille XSS'), MarketWithdrawal::of($status['imperium.logs'], '1.1.0'));
        self::assertNull(MarketWithdrawal::of($status['imperium.logs'], '1.2.0'));
        self::assertEquals(new MarketWithdrawal('plugin', 'Abandonné par son éditeur'), MarketWithdrawal::of($status['imperium.hello'], '1.3.0'));
    }

    private function marketConfig(): \App\Plugin\Marketplace\MarketplaceConfig
    {
        return new \App\Plugin\Marketplace\MarketplaceConfig(new \App\Settings\SettingsStore($this->createStub(\Doctrine\ORM\EntityManagerInterface::class)), 'http://market.test');
    }
}
