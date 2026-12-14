<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugin;

use App\Plugin\InvalidPluginException;
use App\Plugin\Package\SafeZipExtractor;
use App\Plugin\Registry\PluginRegistry;
use App\Plugin\Registry\RegistryEntry;
use PHPUnit\Framework\TestCase;

final class PluginRegistryTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/icc-registry-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/imperium.hello/1.0.0', 0o755, true);
        mkdir($this->dir.'/imperium.old/1.0.0', 0o755, true);
    }

    protected function tearDown(): void
    {
        SafeZipExtractor::removeTree($this->dir);
    }

    public function testWriteThenLoadKeepsOnlyCompatiblePresentPlugins(): void
    {
        PluginRegistry::write($this->dir, [
            new RegistryEntry('imperium.hello', '1.0.0', '^0.1', 'Plugin\\Imperium\\Hello\\', 'Plugin\\Imperium\\Hello\\HelloPlugin'),
            new RegistryEntry('imperium.old', '1.0.0', '^9.0', null, null),
            new RegistryEntry('imperium.missing', '1.0.0', '^0.1', null, null),
        ]);

        $registry = PluginRegistry::load($this->dir);

        self::assertCount(3, $registry->entries());
        self::assertSame(['imperium.hello'], array_map(static fn (RegistryEntry $e): string => $e->id, $registry->active('0.1.0')));
        self::assertStringStartsWith('p', $registry->fingerprint('0.1.0'));
        self::assertSame('core', PluginRegistry::load($this->dir.'/absent')->fingerprint('0.1.0'));
    }

    public function testFingerprintChangesWithActivePlugins(): void
    {
        PluginRegistry::write($this->dir, [new RegistryEntry('imperium.hello', '1.0.0', '^0.1', null, null)]);
        $first = PluginRegistry::load($this->dir)->fingerprint('0.1.0');
        PluginRegistry::write($this->dir, [new RegistryEntry('imperium.hello', '1.0.0', '^0.1', null, null), new RegistryEntry('imperium.old', '1.0.0', '^0.1', null, null)]);

        self::assertNotSame($first, PluginRegistry::load($this->dir)->fingerprint('0.1.0'));
    }

    public function testPluginsLoadAfterTheirDependenciesAndOnlyWhenTheyAreSatisfied(): void
    {
        foreach (['imperium.tmdb/1.2.0', 'imperium.stars/1.0.0', 'imperium.fans/1.0.0', 'imperium.orphan/1.0.0', 'imperium.picky/1.0.0'] as $path) {
            mkdir($this->dir.'/'.$path, 0o755, true);
        }
        PluginRegistry::write($this->dir, [
            new RegistryEntry('imperium.fans', '1.0.0', '^0.1', null, null, ['imperium.stars' => '^1.0']),
            new RegistryEntry('imperium.stars', '1.0.0', '^0.1', null, null, ['imperium.tmdb' => '^1.2']),
            new RegistryEntry('imperium.tmdb', '1.2.0', '^0.1', null, null),
            new RegistryEntry('imperium.orphan', '1.0.0', '^0.1', null, null, ['imperium.absent' => '^1.0']),
            new RegistryEntry('imperium.picky', '1.0.0', '^0.1', null, null, ['imperium.tmdb' => '^2.0']),
        ]);

        $registry = PluginRegistry::load($this->dir);

        self::assertSame(['imperium.stars' => '^1.0'], $registry->entries()[0]->dependencies, 'dépendances relues depuis le registre');
        self::assertSame(['imperium.tmdb', 'imperium.stars', 'imperium.fans'], array_map(static fn (RegistryEntry $e): string => $e->id, $registry->active('0.1.0')));
    }

    public function testOptionalDependenciesLoadFirstWhenPresentAndAreIgnoredWhenAbsent(): void
    {
        foreach (['imperium.tmdb/1.2.0', 'imperium.immich/1.0.0', 'imperium.celebs/2.0.0', 'imperium.alone/1.0.0', 'imperium.strict/1.0.0', 'imperium.ping/1.0.0', 'imperium.pong/1.0.0'] as $path) {
            mkdir($this->dir.'/'.$path, 0o755, true);
        }
        PluginRegistry::write($this->dir, [
            new RegistryEntry('imperium.celebs', '2.0.0', '^0.1', null, null, ['imperium.tmdb' => '^1.2'], ['imperium.immich' => '^1.0', 'imperium.absent' => '^1.0']),
            new RegistryEntry('imperium.alone', '1.0.0', '^0.1', null, null, [], ['imperium.absent' => '^1.0']),
            new RegistryEntry('imperium.strict', '1.0.0', '^0.1', null, null, [], ['imperium.immich' => '^2.0']), // version chargée incompatible
            new RegistryEntry('imperium.ping', '1.0.0', '^0.1', null, null, [], ['imperium.pong' => '^1.0']), // cycle facultatif
            new RegistryEntry('imperium.pong', '1.0.0', '^0.1', null, null, [], ['imperium.ping' => '^1.0']),
            new RegistryEntry('imperium.immich', '1.0.0', '^0.1', null, null),
            new RegistryEntry('imperium.tmdb', '1.2.0', '^0.1', null, null),
        ]);

        $registry = PluginRegistry::load($this->dir);
        $active = array_map(static fn (RegistryEntry $e): string => $e->id, $registry->active('0.1.0'));

        self::assertSame(['imperium.absent' => '^1.0', 'imperium.immich' => '^1.0'], array_values(array_filter($registry->entries(), static fn (RegistryEntry $e): bool => 'imperium.celebs' === $e->id))[0]->optionalDependencies, 'relues depuis le registre');
        self::assertContains('imperium.alone', $active, 'dépendance facultative absente : chargé quand même');
        self::assertNotContains('imperium.strict', $active, 'dépendance facultative chargée mais incompatible : non chargé');
        self::assertContains('imperium.ping', $active, 'cycle de dépendances facultatives : les deux sont chargés');
        self::assertContains('imperium.pong', $active);
        self::assertLessThan(array_search('imperium.celebs', $active, true), array_search('imperium.immich', $active, true), 'facultatif chargé avant');
        self::assertLessThan(array_search('imperium.celebs', $active, true), array_search('imperium.tmdb', $active, true));
    }

    public function testRegistryWithoutDependenciesKeepsItsFingerprint(): void
    {
        $entry = new RegistryEntry('imperium.hello', '1.0.0', '^0.1', null, null);

        self::assertArrayNotHasKey('dependencies', $entry->toArray());
        self::assertArrayNotHasKey('optionalDependencies', $entry->toArray());
        self::assertSame(['imperium.tmdb' => '^1.2'], RegistryEntry::fromArray([...$entry->toArray(), 'dependencies' => ['imperium.tmdb' => '^1.2']])->dependencies);
    }

    public function testTamperedRegistryIsRejected(): void
    {
        file_put_contents($this->dir.'/registry.json', json_encode(['schema' => 1, 'plugins' => [
            ['id' => 'imperium.hello', 'version' => '1.0.0', 'core' => '*', 'namespace' => 'App\\', 'bundle' => 'App\\Kernel'],
        ]]));

        $this->expectException(InvalidPluginException::class);
        PluginRegistry::load($this->dir);
    }
}
