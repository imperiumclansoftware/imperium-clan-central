<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugins;

use App\I18n\TranslationProviders;
use App\I18n\Translator;
use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Settings\PluginSettingsReader;
use PHPUnit\Framework\TestCase;
use Plugin\Imperium\Celebrities\Service\CelebrityCatalog;
use Plugin\Imperium\Tmdb\Service\Tmdb;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/** Plugin de fonctionnalité imperium.celebrities, qui dépend du plugin de service imperium.tmdb. */
final class CelebritiesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        spl_autoload_register(static function (string $class): void {
            foreach (['Plugin\\Imperium\\Tmdb\\' => 'imperium-tmdb', 'Plugin\\Imperium\\Celebrities\\' => 'imperium-celebrities'] as $prefix => $dir) {
                if (str_starts_with($class, $prefix)) {
                    require_once \dirname(__DIR__, 4).'/plugins/'.$dir.'/backend/src/'.str_replace('\\', '/', substr($class, \strlen($prefix))).'.php';
                }
            }
        });
    }

    public function testManifestDeclaresTheTmdbDependency(): void
    {
        $root = \dirname(__DIR__, 4).'/plugins';
        $celebrities = PluginManifest::fromFile($root.'/imperium-celebrities/plugin.json');
        $tmdb = PluginManifest::fromFile($root.'/imperium-tmdb/plugin.json');

        self::assertSame(['imperium.tmdb' => '^1.2'], $celebrities->dependencies);
        self::assertTrue(\Composer\Semver\Semver::satisfies($tmdb->version, $celebrities->dependencies['imperium.tmdb']), 'la version livrée de TMDB satisfait la contrainte');
    }

    public function testPersonIsReducedAndValidated(): void
    {
        $person = [
            'id' => 6384, 'name' => 'Keanu Reeves', 'known_for_department' => 'Acting', 'profile_path' => '/4D0PpNI0kmP58hgrwGC3wCjxhnm.jpg',
            'biography' => "Ligne 1\nLigne 2\x07", 'birthday' => '1964-09-02', 'deathday' => null, 'place_of_birth' => 'Beirut, Lebanon',
            'also_known_as' => ['Киану Ривз', 42], 'external_ids' => ['imdb_id' => 'nm0000206'],
            'images' => ['profiles' => [['file_path' => '/4D0PpNI0kmP58hgrwGC3wCjxhnm.jpg'], ['file_path' => '../../etc/passwd.jpg']]],
            'combined_credits' => [
                'cast' => [
                    ['id' => 603, 'media_type' => 'movie', 'title' => 'The Matrix', 'character' => 'Neo', 'release_date' => '1999-03-31', 'poster_path' => '/f89U3ADr1oiB1s9GkdPOEpXUk5H.jpg', 'vote_average' => 8.2, 'vote_count' => 25000],
                    ['id' => 1, 'media_type' => 'movie', 'title' => 'Projet annoncé', 'character' => 'X', 'release_date' => ''],
                    ['id' => 245891, 'media_type' => 'movie', 'title' => 'John Wick', 'character' => 'John Wick', 'release_date' => '2014-10-22', 'poster_path' => 'javascript:alert(1)'],
                    ['id' => 9, 'media_type' => 'person', 'name' => 'Ignoré'],
                ],
                'crew' => [['id' => 603, 'media_type' => 'movie', 'title' => 'The Matrix', 'job' => 'Stunts', 'release_date' => '1999-03-31']],
            ],
        ];
        $catalog = new CelebrityCatalog($this->tmdb(new MockHttpClient(new MockResponse((string) json_encode($person), ['http_code' => 200]))));

        $detail = $catalog->person(6384);

        self::assertSame('Keanu Reeves', $detail['name']);
        self::assertSame("Ligne 1\nLigne 2", $detail['biography']);
        self::assertSame('nm0000206', $detail['imdbId']);
        self::assertSame(['Киану Ривз'], $detail['alsoKnownAs']);
        self::assertSame(['/4D0PpNI0kmP58hgrwGC3wCjxhnm.jpg'], $detail['photos']);
        self::assertSame(['Projet annoncé', 'John Wick', 'The Matrix'], array_column($detail['credits'], 'title'));
        self::assertSame(['Neo', 'Stunts'], $detail['credits'][2]['roles'], 'rôle et poste fusionnés pour une même œuvre');
        self::assertNull($detail['credits'][1]['posterPath'], 'chemin d’image non conforme écarté');
    }

    public function testPopularPeopleComeFromTheTmdbService(): void
    {
        $urls = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse((string) json_encode(['page' => 1, 'total_pages' => 9000, 'results' => [
                ['id' => 6384, 'name' => 'Keanu Reeves', 'known_for_department' => 'Acting', 'known_for' => [['title' => 'The Matrix'], ['name' => 'Swedish Dicks']]],
                ['id' => 0, 'name' => 'Sans identifiant'],
            ]]), ['http_code' => 200]);
        });

        $page = (new CelebrityCatalog($this->tmdb($client)))->popular(2);

        self::assertStringContainsString('/3/person/popular?', $urls[0]);
        self::assertSame(500, $page['totalPages']);
        self::assertSame([['id' => 6384, 'name' => 'Keanu Reeves', 'profilePath' => null, 'department' => 'Acting', 'knownFor' => ['The Matrix', 'Swedish Dicks']]], $page['results']);
    }

    private function tmdb(MockHttpClient $client): Tmdb
    {
        $reader = new class(['apiToken' => 'jeton', 'includeAdult' => false]) implements PluginSettingsReader {
            /** @param array<string, string|int|bool> $values */
            public function __construct(private readonly array $values)
            {
            }

            public function get(string $pluginId, string $code): string|int|bool|null
            {
                return $this->values[$code] ?? null;
            }
        };
        $limiter = new RateLimiterFactory(['id' => 'tmdb', 'policy' => 'token_bucket', 'limit' => 40, 'rate' => ['interval' => '1 second', 'amount' => 40]], new InMemoryStorage());

        return new Tmdb($client, $reader, new Translator(new TranslationProviders([]), new RequestStack()), new ArrayAdapter(), $limiter, new NullLogger());
    }
}
