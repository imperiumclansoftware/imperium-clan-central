<?php

declare(strict_types=1);

/*
 * Market de DÉVELOPPEMENT : sert le catalogue construit par pack.php selon docs/plugins/marketplace-api.md.
 *
 *   php -S 127.0.0.1:8090 tools/dev-market/router.php
 */

$catalogFile = __DIR__.'/var/catalog.json';
$catalog = is_file($catalogFile) ? json_decode((string) file_get_contents($catalogFile), true, 32, JSON_THROW_ON_ERROR) : [];
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

$json = static function (mixed $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};
$summary = static fn (array $p): array => array_intersect_key($p, array_flip(['id', 'name', 'vendor', 'summary', 'latestVersion']));
$id = '[a-z][a-z0-9-]*\.[a-z][a-z0-9-]*';
$version = '\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?';

if ('/api/v1/plugins' === $path) {
    $q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
    $items = array_values(array_filter($catalog, static fn (array $p): bool => '' === $q
        || str_contains(mb_strtolower($p['name'].' '.$p['summary'].' '.$p['id']), $q)));
    $json(['items' => array_map($summary, $items), 'page' => 1, 'total' => count($items)]);
}
if (preg_match("#^/api/v1/plugins/($id)$#", $path, $m) && isset($catalog[$m[1]])) {
    $p = $catalog[$m[1]];
    $releases = array_map(static fn (array $r): array => array_intersect_key($r, array_flip(['version', 'core', 'publishedAt', 'changelog'])), array_values($p['releases']));
    $json([...$summary($p), 'description' => $p['description'], 'releases' => $releases]);
}
if (preg_match("#^/api/v1/plugins/($id)/releases/($version)$#", $path, $m) && isset($catalog[$m[1]]['releases'][$m[2]])) {
    $json(['id' => $m[1], ...$catalog[$m[1]]['releases'][$m[2]], 'downloadUrl' => "/api/v1/plugins/{$m[1]}/releases/{$m[2]}/download"]);
}
if (preg_match("#^/api/v1/plugins/($id)/releases/($version)/download$#", $path, $m) && isset($catalog[$m[1]]['releases'][$m[2]])) {
    $file = __DIR__.'/var/packages/'.$m[1].'-'.$m[2].'.zip';
    header('Content-Type: application/zip');
    header('Content-Length: '.filesize($file));
    readfile($file);
    exit;
}
$json(['error' => 'Introuvable.'], 404);
