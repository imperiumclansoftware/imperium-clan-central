<?php

declare(strict_types=1);

namespace App\Plugin\Marketplace;

use App\Plugin\InvalidPluginException;
use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Manifest\PluginType;
use Composer\Semver\VersionParser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Client du market (contrat : docs/plugins/marketplace-api.md).
 *
 * Toute réponse est revalidée champ par champ : le navigateur ne reçoit jamais le JSON brut du market.
 * Les archives ne sont téléchargées que depuis l'origine du market (pas de SSRF via downloadUrl).
 */
final readonly class MarketplaceClient
{
    public const int MAX_ARCHIVE_BYTES = 50 * 1024 * 1024;
    private const int MAX_PAGE_SIZE = 50;
    public const int MAX_TRANSLATIONS = 5000;
    public const string LOCALE_PATTERN = '/^[a-z]{2,3}(-[A-Z]{2})?$/';

    private HttpClientInterface $client;

    public function __construct(
        HttpClientInterface $client,
        private MarketplaceConfig $config,
        #[Autowire('%env(default::ICC_MARKETPLACE_TOKEN)%')] private ?string $token = null,
    ) {
        // Pas de redirection : downloadUrl doit rester sur l'origine du market.
        $this->client = $client->withOptions([
            'headers' => ['Accept' => 'application/json', 'User-Agent' => 'ImperiumClanCentral'],
            'timeout' => 10,
            'max_redirects' => 0,
        ]);
    }

    /**
     * Test de connexion à un market (installation, Administration → Plugins) : clés de signature publiées et nombre
     * de plugins. Rien n'est enregistré ; l'adresse est d'abord normalisée (MarketplaceConfig::normalize()).
     *
     * @return array{url: string, keys: array<string, string>, plugins: int}
     */
    public function probe(string $url): array
    {
        $url = MarketplaceConfig::normalize($url);
        try {
            $keys = $this->decode($this->client->request('GET', '/api/v1/keys', ['base_uri' => $url, 'timeout' => 8, 'max_duration' => 15]));
            $catalog = $this->decode($this->client->request('GET', '/api/v1/plugins', ['base_uri' => $url, 'query' => ['limit' => 1], 'timeout' => 8, 'max_duration' => 15]));
        } catch (HttpException $e) {
            throw new MarketplaceException('Market injoignable : vérifiez l’adresse et que ce serveur peut la joindre.', [], $e);
        }
        $valid = [];
        foreach (\array_slice($keys, 0, 10, true) as $keyId => $publicKey) {
            $raw = \is_string($publicKey) ? base64_decode($publicKey, true) : false;
            if (\is_string($keyId) && 1 === preg_match('/^[A-Za-z0-9._-]{1,64}$/', $keyId) && false !== $raw && \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === \strlen($raw)) {
                $valid[$keyId] = $publicKey;
            }
        }
        if ([] === $valid) {
            throw new MarketplaceException('Ce serveur ne publie aucune clé de signature : est-ce bien un market Imperium Clan ?');
        }

        return ['url' => $url, 'keys' => $valid, 'plugins' => self::int($catalog, 'total')];
    }

    /** @throws MarketplaceException aucun market configuré */
    private function baseUrl(): string
    {
        return $this->config->url() ?? throw new MarketplaceException('Aucun market configuré : renseignez son adresse dans Administration → Plugins.');
    }

    /** @return array{items: list<CatalogItem>, page: int, total: int} */
    public function catalog(int $page = 1, string $query = ''): array
    {
        $data = $this->getJson('/api/v1/plugins', [
            'page' => max(1, min($page, 1000)),
            'limit' => self::MAX_PAGE_SIZE,
            'q' => mb_substr(trim($query), 0, 100),
        ]);

        $items = [];
        foreach (\array_slice(self::list($data, 'items'), 0, self::MAX_PAGE_SIZE) as $item) {
            $items[] = self::catalogItem($item);
        }

        return ['items' => $items, 'page' => self::int($data, 'page'), 'total' => self::int($data, 'total')];
    }

    /** @return array{plugin: CatalogItem, description: string, releases: list<Release>} */
    public function plugin(string $pluginId): array
    {
        self::assertId($pluginId);
        $data = $this->getJson('/api/v1/plugins/'.$pluginId);
        $plugin = self::catalogItem($data);
        if ($plugin->id !== $pluginId) {
            throw new MarketplaceException('Réponse du market incohérente.');
        }

        $releases = [];
        foreach (\array_slice(self::list($data, 'releases'), 0, 100) as $release) {
            $releases[] = new Release(
                $pluginId,
                self::version($release, 'version'),
                self::constraint($release),
                self::date($release),
                self::string($release, 'changelog', 2000, required: false),
                dependencies: self::dependencies($release, $pluginId),
            );
        }

        return ['plugin' => $plugin, 'description' => self::string($data, 'description', 2000, required: false), 'releases' => $releases];
    }

    /** Détail d'une version avec ses informations d'intégrité. */
    public function release(string $pluginId, string $version): Release
    {
        self::assertId($pluginId);
        if (1 !== preg_match(PluginManifest::VERSION_PATTERN, $version)) {
            throw new MarketplaceException('Version invalide.');
        }

        $data = $this->getJson('/api/v1/plugins/'.$pluginId.'/releases/'.$version);
        $sha256 = self::string($data, 'sha256', 64);
        $size = self::int($data, 'size');
        if (1 !== preg_match('/^[0-9a-f]{64}$/', $sha256) || $size < 1 || $size > self::MAX_ARCHIVE_BYTES
            || self::string($data, 'id', 64) !== $pluginId || self::version($data, 'version') !== $version) {
            throw new MarketplaceException('Métadonnées de version invalides.');
        }

        return new Release(
            $pluginId,
            $version,
            self::constraint($data),
            self::date($data),
            self::string($data, 'changelog', 2000, required: false),
            $size,
            $sha256,
            self::string($data, 'keyId', 64),
            self::string($data, 'signature', 100),
            $this->sameOriginUrl(self::string($data, 'downloadUrl', 2048)),
            self::dependencies($data, $pluginId),
        );
    }

    /** Télécharge l'archive dans $destination en plafonnant sa taille ; renvoie son empreinte SHA-256. */
    public function download(Release $release, string $destination): string
    {
        if (null === $release->downloadUrl || null === $release->size) {
            throw new \LogicException('Version sans informations de téléchargement.');
        }

        $out = fopen($destination, 'x');
        if (false === $out) {
            throw new \RuntimeException('Fichier temporaire inaccessible.');
        }
        $hash = hash_init('sha256');
        $received = 0;

        try {
            $response = $this->client->request('GET', $release->downloadUrl, [
                'headers' => $this->authHeaders() + ['Accept' => 'application/zip'],
                'timeout' => 30,
                'max_duration' => 300,
                'buffer' => false,
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new MarketplaceException('Téléchargement refusé par le market (HTTP {status}).', ['status' => $response->getStatusCode()]);
            }
            foreach ($this->client->stream($response) as $chunk) {
                $content = $chunk->getContent();
                $received += \strlen($content);
                if ($received > $release->size) {
                    $response->cancel();
                    throw new MarketplaceException('Archive plus volumineuse qu\'annoncé.');
                }
                hash_update($hash, $content);
                fwrite($out, $content);
            }
        } catch (HttpException $e) {
            throw new MarketplaceException('Téléchargement impossible depuis le market.', [], $e);
        } finally {
            fclose($out);
        }

        if ($received !== $release->size) {
            throw new MarketplaceException('Archive incomplète.');
        }

        return hash_final($hash);
    }

    /**
     * Retraits signalés par le market pour des plugins installés : plugin entier ou certaines versions, avec le motif.
     *
     * @param list<string> $ids
     *
     * @return array<string, array{disabled: bool, reason: string, disabledReleases: array<string, string>}>
     */
    public function status(array $ids): array
    {
        $ids = array_values(array_filter($ids, static fn (string $id): bool => 1 === preg_match(PluginManifest::ID_PATTERN, $id)));
        if ([] === $ids) {
            return [];
        }
        $status = [];
        foreach (\array_slice(self::list($this->getJson('/api/v1/status', ['ids' => implode(',', \array_slice($ids, 0, 50))]), 'items'), 0, 50) as $item) {
            $id = self::string($item, 'id', 64);
            if (!\in_array($id, $ids, true)) {
                continue;
            }
            $releases = [];
            foreach (\is_array($item['disabledReleases'] ?? null) ? \array_slice($item['disabledReleases'], 0, 200, true) : [] as $version => $reason) {
                if (\is_string($version) && 1 === preg_match(PluginManifest::VERSION_PATTERN, $version) && \is_string($reason)) {
                    $releases[$version] = mb_substr($reason, 0, 500);
                }
            }
            $status[$id] = [
                'disabled' => true === ($item['disabled'] ?? false),
                'reason' => self::string($item, 'reason', 500, required: false),
                'disabledReleases' => $releases,
            ];
        }

        return $status;
    }

    /**
     * Paquets de traductions validés par la modération du market.
     *
     * @return list<array{domain: string, locale: string, version: int, count: int, updatedAt: ?\DateTimeImmutable}>
     */
    public function translationPacks(string $locale = ''): array
    {
        $query = '' !== $locale ? ['locale' => self::assertLocale($locale)] : [];
        $packs = [];
        foreach (\array_slice(self::list($this->getJson('/api/v1/translations', $query), 'items'), 0, 500) as $item) {
            $packs[] = [
                'domain' => self::domain(self::string($item, 'domain', 64)),
                'locale' => self::assertLocale(self::string($item, 'locale', 16)),
                'version' => self::int($item, 'version'),
                'count' => self::int($item, 'count'),
                'updatedAt' => self::date(['publishedAt' => $item['updatedAt'] ?? null]),
            ];
        }

        return $packs;
    }

    /**
     * Contenu d'un paquet de traductions : texte source → traduction (chaînes revalidées).
     *
     * @return array{version: int, entries: array<string, string>}
     */
    public function translationPack(string $domain, string $locale): array
    {
        $data = $this->getJson('/api/v1/translations/'.self::domain($domain).'/'.self::assertLocale($locale));
        if (($data['domain'] ?? null) !== $domain || ($data['locale'] ?? null) !== $locale || !\is_array($data['entries'] ?? null)) {
            throw new MarketplaceException('Réponse du market incohérente.');
        }

        return ['version' => self::int($data, 'version'), 'entries' => self::entries($data['entries'])];
    }

    /**
     * Soumet des traductions à la modération du market (jeton d'instance requis).
     *
     * @param array<string, string> $entries texte source → traduction
     *
     * @return array{id: string, status: string}
     */
    public function submitTranslations(string $domain, string $locale, array $entries): array
    {
        if (null === $this->token || '' === $this->token) {
            throw new MarketplaceException('Jeton du market absent : configurez ICC_MARKETPLACE_TOKEN pour partager des traductions.');
        }
        try {
            $response = $this->client->request('POST', '/api/v1/translations/contributions', [
                'base_uri' => $this->baseUrl(),
                'headers' => $this->authHeaders(),
                'json' => ['domain' => self::domain($domain), 'locale' => self::assertLocale($locale), 'entries' => self::entries($entries)],
            ]);
            $status = $response->getStatusCode();
            if (401 === $status || 403 === $status) {
                throw new MarketplaceException('Jeton du market refusé (HTTP {status}).', ['status' => $status]);
            }
            $data = 202 === $status ? $this->decode($response, 202) : $this->decode($response);
        } catch (HttpException $e) {
            throw new MarketplaceException('Market injoignable.', [], $e);
        }

        return ['id' => self::contributionId($data), 'status' => self::contributionStatus($data)];
    }

    /** @return array{id: string, status: string, reason: string} état d'une contribution de cette instance */
    public function contribution(string $id): array
    {
        if (1 !== preg_match('/^[0-9a-f-]{36}$/', $id)) {
            throw new MarketplaceException('Réponse du market incohérente.');
        }
        $data = $this->getJson('/api/v1/translations/contributions/'.$id);

        return ['id' => self::contributionId($data), 'status' => self::contributionStatus($data), 'reason' => self::string($data, 'reason', 500, required: false)];
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    private function getJson(string $path, array $query = []): array
    {
        try {
            $response = $this->client->request('GET', $path, ['base_uri' => $this->baseUrl(), 'query' => $query, 'headers' => $this->authHeaders()]);

            return $this->decode($response);
        } catch (HttpException $e) {
            throw new MarketplaceException('Market injoignable.', [], $e);
        }
    }

    /** @return array<mixed> */
    private function decode(ResponseInterface $response, int $expected = 200): array
    {
        $status = $response->getStatusCode();
        if (404 === $status) {
            throw new MarketplaceException('Plugin ou version introuvable sur le market.');
        }
        if ($expected !== $status || !str_starts_with($response->getHeaders()['content-type'][0] ?? '', 'application/json')) {
            throw new MarketplaceException('Réponse inattendue du market (HTTP {status}).', ['status' => $status]);
        }
        $body = $response->getContent();
        if (\strlen($body) > 1024 * 1024) {
            throw new MarketplaceException('Réponse du market trop volumineuse.');
        }

        try {
            $data = json_decode($body, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new MarketplaceException('Réponse du market illisible.');
        }

        return \is_array($data) ? $data : throw new MarketplaceException('Réponse du market illisible.');
    }

    /** @return array<string, string> */
    private function authHeaders(): array
    {
        return null !== $this->token && '' !== $this->token ? ['Authorization' => 'Bearer '.$this->token] : [];
    }

    private function sameOriginUrl(string $url): string
    {
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $this->baseUrl().$url;
        }

        $origin = static fn (string $u): array => [
            strtolower((string) parse_url($u, \PHP_URL_SCHEME)),
            strtolower((string) parse_url($u, \PHP_URL_HOST)),
            parse_url($u, \PHP_URL_PORT),
        ];
        if (null !== parse_url($url, \PHP_URL_USER) || $origin($url) !== $origin($this->baseUrl())) {
            throw new MarketplaceException('URL de téléchargement hors du market refusée.');
        }

        return $url;
    }

    private static function catalogItem(mixed $item): CatalogItem
    {
        $item = \is_array($item) ? $item : [];
        $id = self::string($item, 'id', 64);
        self::assertId($id);

        return new CatalogItem(
            $id,
            self::string($item, 'name', 80),
            self::string($item, 'vendor', 80),
            self::string($item, 'summary', 300, required: false),
            self::version($item, 'latestVersion'),
            (PluginType::tryFrom(\is_string($item['type'] ?? null) ? $item['type'] : '') ?? PluginType::Feature)->value,
            self::dependencies($item, $id),
        );
    }

    /**
     * Champ facultatif `dependencies` : mêmes règles que dans plugin.json.
     *
     * @param array<mixed> $data
     *
     * @return array<string, string>
     */
    private static function dependencies(array $data, string $pluginId): array
    {
        $value = $data['dependencies'] ?? [];
        try {
            return PluginManifest::parseDependencies($value, $pluginId);
        } catch (InvalidPluginException) {
            throw new MarketplaceException('Réponse du market : "{field}" invalide.', ['field' => 'dependencies']);
        }
    }

    /** Domaine de traduction : « core » ou identifiant de plugin. */
    private static function domain(string $domain): string
    {
        return 'core' === $domain || 1 === preg_match(PluginManifest::ID_PATTERN, $domain) ? $domain : throw new MarketplaceException('Domaine de traduction invalide.');
    }

    private static function assertLocale(string $locale): string
    {
        return 1 === preg_match(self::LOCALE_PATTERN, $locale) ? $locale : throw new MarketplaceException('Code de langue invalide.');
    }

    /** @return array<string, string> */
    private static function entries(mixed $entries): array
    {
        $out = [];
        foreach (\is_array($entries) ? \array_slice($entries, 0, self::MAX_TRANSLATIONS, true) : [] as $source => $translation) {
            if (\is_string($source) && \is_string($translation) && '' !== $source && '' !== $translation
                && mb_strlen($source) <= 2000 && mb_strlen($translation) <= 2000 && mb_check_encoding($source.$translation, 'UTF-8')) {
                $out[$source] = $translation;
            }
        }

        return $out;
    }

    /** @param array<mixed> $data */
    private static function contributionId(array $data): string
    {
        $id = self::string($data, 'id', 36);

        return 1 === preg_match('/^[0-9a-f-]{36}$/', $id) ? $id : throw new MarketplaceException('Réponse du market : "{field}" invalide.', ['field' => 'id']);
    }

    /** @param array<mixed> $data */
    private static function contributionStatus(array $data): string
    {
        $status = self::string($data, 'status', 16);

        return \in_array($status, ['pending', 'accepted', 'rejected'], true) ? $status : throw new MarketplaceException('Réponse du market : "{field}" invalide.', ['field' => 'status']);
    }

    private static function assertId(string $id): void
    {
        if (1 !== preg_match(PluginManifest::ID_PATTERN, $id)) {
            throw new MarketplaceException('Identifiant de plugin invalide.');
        }
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<array<mixed>>
     */
    private static function list(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!\is_array($value) || !array_is_list($value)) {
            throw new MarketplaceException('Réponse du market : "{field}" invalide.', ['field' => $key]);
        }

        return array_map(static fn (mixed $v): array => \is_array($v) ? $v : [], $value);
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $key, int $max, bool $required = true): string
    {
        $value = $data[$key] ?? ($required ? null : '');
        if (!\is_string($value) || ($required && '' === $value) || mb_strlen($value) > $max || !mb_check_encoding($value, 'UTF-8')) {
            throw new MarketplaceException('Réponse du market : "{field}" invalide.', ['field' => $key]);
        }

        return $value;
    }

    /** @param array<mixed> $data */
    private static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;

        return \is_int($value) && $value >= 0 ? $value : throw new MarketplaceException('Réponse du market : "{field}" invalide.', ['field' => $key]);
    }

    /** @param array<mixed> $data */
    private static function version(array $data, string $key): string
    {
        $value = self::string($data, $key, 32);

        return 1 === preg_match(PluginManifest::VERSION_PATTERN, $value) ? $value : throw new MarketplaceException('Réponse du market : version invalide.');
    }

    /** @param array<mixed> $data */
    private static function constraint(array $data): string
    {
        $value = self::string($data, 'core', 64);
        try {
            (new VersionParser())->parseConstraints($value);
        } catch (\UnexpectedValueException) {
            throw new MarketplaceException('Réponse du market : contrainte "core" invalide.');
        }

        return $value;
    }

    /** @param array<mixed> $data */
    private static function date(array $data): ?\DateTimeImmutable
    {
        $value = $data['publishedAt'] ?? null;
        if (!\is_string($value)) {
            return null;
        }

        return \DateTimeImmutable::createFromFormat(\DATE_ATOM, $value) ?: null;
    }
}
