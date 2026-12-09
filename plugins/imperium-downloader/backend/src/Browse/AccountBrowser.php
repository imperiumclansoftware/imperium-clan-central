<?php

declare(strict_types=1);

namespace Plugin\Imperium\Downloader\Browse;

use App\I18n\Translator;
use App\Plugin\Package\SafeZipExtractor;
use Plugin\Imperium\Downloader\Download\CookieJar;
use Plugin\Imperium\Downloader\Download\DownloaderSettings;
use Plugin\Imperium\Downloader\Download\Toolbox;
use Plugin\Imperium\Downloader\Download\ToolEnvironment;
use Plugin\Imperium\Downloader\Download\ToolFailure;
use Plugin\Imperium\Downloader\Platform\AccountUrl;
use Plugin\Imperium\Downloader\Platform\Platform;
use Plugin\Imperium\Downloader\Platform\Tool;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Publications récentes d'un compte public, page par page, sans rien télécharger : yt-dlp (YouTube, TikTok) ou
 * gallery-dl (Instagram, Facebook) en mode simulation, avec les cookies de la plateforme s'ils sont renseignés.
 * Les pages sont mises en cache quelques minutes (même compte, même page : un seul appel aux plateformes).
 *
 * @phpstan-import-type Post from ListingParser
 */
final readonly class AccountBrowser
{
    public const int PAGE_SIZE = 12;
    public const int MAX_PAGE = 20;
    private const int TIMEOUT = 90;
    private const int CACHE_SECONDS = 900;

    public function __construct(
        private Toolbox $toolbox,
        private DownloaderSettings $settings,
        private CacheInterface $cache,
    ) {
    }

    /**
     * Le jeu de cookies fait partie de la clé de cache : en changer (nouvelle session) invalide les pages vues.
     *
     * @return array{title: string|null, posts: list<Post>, hasMore: bool}
     *
     * @throws BrowseException message source (français) pour le membre, détail pour les gestionnaires
     */
    public function page(AccountUrl $account, int $page): array
    {
        $page = max(1, min($page, self::MAX_PAGE));
        $cookies = $this->settings->cookies($account->platform);
        $key = 'imperium_downloader.browse.'.hash('xxh128', $account->url.'|'.$page.'|'.($cookies ?? ''));

        /** @var array{title: string|null, posts: list<Post>, hasMore: bool} $listing valeur de fetch(), relue du cache */
        $listing = $this->cache->get($key, function (ItemInterface $item) use ($account, $page, $cookies): array {
            $item->expiresAfter(self::CACHE_SECONDS);

            return $this->fetch($account, $page, $cookies);
        });

        return $listing;
    }

    /** @return array{title: string|null, posts: list<Post>, hasMore: bool} */
    private function fetch(AccountUrl $account, int $page, ?string $cookies): array
    {
        $tool = \in_array($account->platform, [Platform::YouTube, Platform::TikTok], true) ? Tool::YtDlp : Tool::GalleryDl;
        $executable = $this->toolbox->path($tool) ?? throw new BrowseException(Translator::mark('L’outil nécessaire pour parcourir ce compte n’est pas installé sur le serveur.'));

        $work = sys_get_temp_dir().'/icc-dl-browse-'.bin2hex(random_bytes(8));
        if (!mkdir($work, 0o700)) {
            throw new BrowseException(Translator::mark('Parcours du compte impossible.'));
        }
        try {
            $cookieFile = null === $cookies ? null : CookieJar::write($account->platform, $cookies, $work);
            // Une publication de plus que la page : indique s'il en reste.
            $first = ($page - 1) * self::PAGE_SIZE + 1;
            $last = $first + self::PAGE_SIZE;
            $process = new Process(self::command($tool, $executable, $account, $first, $last, $cookieFile), $work, ToolEnvironment::variables($work));
            $process->setTimeout(self::TIMEOUT);
            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                throw new BrowseException(Translator::mark('La plateforme met trop de temps à répondre : réessayez plus tard.'));
            }

            $listing = Tool::YtDlp === $tool ? ListingParser::ytDlp($process->getOutput()) : ListingParser::galleryDl($process->getOutput(), $account->platform);
            if ([] === $listing['posts'] && (!$process->isSuccessful() || null !== $listing['error'])) {
                $failure = ToolFailure::fromOutput($process->getErrorOutput()."\n".($listing['error'] ?? ''));
                throw new BrowseException($failure->message, $failure->detail);
            }
        } finally {
            SafeZipExtractor::removeTree($work);
        }

        $posts = $listing['posts'];

        return ['title' => $listing['title'], 'posts' => \array_slice($posts, 0, self::PAGE_SIZE), 'hasMore' => \count($posts) > self::PAGE_SIZE && $page < self::MAX_PAGE];
    }

    /** @return list<string> */
    public static function command(Tool $tool, string $executable, AccountUrl $account, int $first, int $last, ?string $cookieFile): array
    {
        $args = match ($tool) {
            Tool::YtDlp => [
                $executable, '--ignore-config', '--use-extractors', 'all,-generic', '--no-cache-dir', '--color', 'never',
                '--flat-playlist', '--dump-single-json', '--playlist-items', $first.':'.$last,
                '--socket-timeout', '30', '--retries', '2',
            ],
            Tool::GalleryDl => [
                $executable, '--config-ignore', '--dump-json', '--post-range', $first.'-'.$last,
                '--option', 'extractor.instagram.videos=true',
            ],
            Tool::Ffmpeg => throw new \LogicException('ffmpeg ne parcourt pas de compte.'),
        };
        if (null !== $cookieFile) {
            array_push($args, '--cookies', $cookieFile);
        }
        array_push($args, '--', $account->url);

        return $args;
    }
}
