<?php

declare(strict_types=1);

/*
 * Market de DÉVELOPPEMENT : empaquette et signe un plugin, puis l'ajoute au catalogue local.
 * Le vrai market (dépôt séparé) applique le même format : docs/plugins/marketplace-api.md.
 *
 *   php tools/dev-market/pack.php examples/plugins/imperium-hello frontend/dist/plugin-hello/browser
 *
 * La clé privée est générée dans tools/dev-market/var/ (ignoré par Git) ; la commande affiche la valeur
 * à mettre dans ICC_PLUGIN_TRUSTED_KEYS côté application.
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage : php pack.php <dossier du plugin> [build Angular du remote]\n");
    exit(1);
}

$var = __DIR__.'/var';
@mkdir($var.'/packages', 0o700, true);

// Clé de signature de développement (jamais utilisée en production).
$keyFile = $var.'/signing.key';
if (!is_file($keyFile)) {
    file_put_contents($keyFile, base64_encode(sodium_crypto_sign_keypair()));
    chmod($keyFile, 0o600);
}
$keyPair = base64_decode((string) file_get_contents($keyFile), true) ?: throw new RuntimeException('Clé illisible.');
$keyId = 'dev-market';

$source = rtrim($argv[1], '/');
$frontend = isset($argv[2]) ? rtrim($argv[2], '/') : null;
$manifest = json_decode((string) file_get_contents($source.'/plugin.json'), true, 16, JSON_THROW_ON_ERROR);
['id' => $id, 'version' => $version] = $manifest;

$archive = $var.'/packages/'.$id.'-'.$version.'.zip';
@unlink($archive);
$zip = new ZipArchive();
$zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL);

$add = static function (string $dir, string $prefix, callable $accept) use ($zip): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $relative = $prefix.substr($file->getPathname(), strlen($dir) + 1);
        if ($file->isFile() && $accept($relative)) {
            $zip->addFile($file->getPathname(), $relative);
        }
    }
};
foreach (['plugin.json', 'README.md', 'LICENSE'] as $root) {
    if (is_file($source.'/'.$root)) {
        $zip->addFile($source.'/'.$root, $root);
    }
}
if (is_dir($source.'/backend')) {
    $add($source.'/backend', 'backend/', static fn (string $p): bool => (bool) preg_match('/\.(php|yaml|json|md)$/', $p));
}
if (null !== $frontend) {
    // Seuls les fichiers du remote : pas d'index.html ni de favicon (mode autonome uniquement).
    $add($frontend, 'frontend/', static fn (string $p): bool => (bool) preg_match('/\.(js|mjs|json|css|svg|png|webp|jpg|woff2|txt)$/', $p)
        && !preg_match('#^frontend/(main|polyfills)-[^/]+\.js$#', $p));
}
$zip->close();

$sha256 = hash_file('sha256', $archive);
$statement = "ICC-PLUGIN-V1\n{$id}\n{$version}\n{$sha256}";
$signature = base64_encode(sodium_crypto_sign_detached($statement, sodium_crypto_sign_secretkey($keyPair)));

$catalogFile = $var.'/catalog.json';
$catalog = is_file($catalogFile) ? json_decode((string) file_get_contents($catalogFile), true, 32, JSON_THROW_ON_ERROR) : [];
$catalog[$id]['id'] = $id;
$catalog[$id]['name'] = $manifest['name'];
$catalog[$id]['vendor'] = $manifest['vendor'];
$catalog[$id]['summary'] = mb_substr($manifest['description'] ?? '', 0, 300);
$catalog[$id]['description'] = $manifest['description'] ?? '';
$catalog[$id]['releases'][$version] = [
    'version' => $version,
    'core' => $manifest['core'],
    'publishedAt' => date(DATE_ATOM),
    'changelog' => '',
    'size' => filesize($archive),
    'sha256' => $sha256,
    'keyId' => $keyId,
    'signature' => $signature,
];
uksort($catalog[$id]['releases'], static fn ($a, $b) => version_compare($b, $a));
$catalog[$id]['latestVersion'] = array_key_first($catalog[$id]['releases']);
file_put_contents($catalogFile, json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

printf("Paquet %s %s : %s (%d octets)\n", $id, $version, $archive, filesize($archive));
printf("Clé à approuver côté application :\nICC_PLUGIN_TRUSTED_KEYS='{\"%s\":\"%s\"}'\n", $keyId, base64_encode(sodium_crypto_sign_publickey($keyPair)));
