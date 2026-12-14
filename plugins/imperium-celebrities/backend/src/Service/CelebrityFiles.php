<?php

declare(strict_types=1);

namespace Plugin\Imperium\Celebrities\Service;

use App\Plugin\Storage\PluginStorage;
use Symfony\Component\Uid\Uuid;

/**
 * Images des galeries dans le stockage du plugin (ICC_PLUGIN_DATA_DIR/imperium.celebrities/images), hors de public/,
 * nommées par UUID. Seuls les JPEG, PNG et WebP vérifiés par leurs octets sont acceptés (jamais de SVG).
 */
final readonly class CelebrityFiles
{
    public const string PLUGIN = 'imperium.celebrities';
    public const string NAME_PATTERN = '/^[0-9a-f-]{36}\.(jpg|png|webp)$/';
    public const int MAX_BYTES = 25 * 1024 * 1024;
    private const array EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(
        private PluginStorage $storage,
    ) {
    }

    /** Type réel d'une image d'après ses premiers octets ; null si ce n'est pas un JPEG, PNG ou WebP. */
    public static function sniff(string $content): ?string
    {
        return match (true) {
            str_starts_with($content, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($content, "\x89PNG\r\n\x1A\n") => 'image/png',
            str_starts_with($content, 'RIFF') && 'WEBP' === substr($content, 8, 4) => 'image/webp',
            default => null,
        };
    }

    /**
     * Enregistre une image ; renvoie son nom, son type et ses dimensions.
     *
     * @return array{name: string, mime: string, width: ?int, height: ?int}
     */
    public function store(string $content): array
    {
        $mime = self::sniff($content);
        if (null === $mime || \strlen($content) > self::MAX_BYTES) {
            throw new \RuntimeException('Image non prise en charge.');
        }
        $size = @getimagesizefromstring($content);
        $name = Uuid::v4()->toRfc4122().'.'.self::EXTENSIONS[$mime];
        $target = $this->directory().'/'.$name;
        if (false === file_put_contents($target.'.tmp', $content) || !rename($target.'.tmp', $target)) {
            @unlink($target.'.tmp');
            throw new \RuntimeException('Image impossible à enregistrer.');
        }
        chmod($target, 0o640);

        return ['name' => $name, 'mime' => $mime, 'width' => \is_array($size) ? $size[0] : null, 'height' => \is_array($size) ? $size[1] : null];
    }

    /** @return array{path: string, type: string}|null */
    public function find(?string $name): ?array
    {
        if (null === $name || 1 !== preg_match(self::NAME_PATTERN, $name, $m)) {
            return null;
        }
        $path = $this->directory().'/'.$name;

        return is_file($path) ? ['path' => $path, 'type' => (string) array_search($m[1], self::EXTENSIONS, true)] : null;
    }

    public function remove(?string $name): void
    {
        $file = $this->find($name);
        if (null !== $file) {
            @unlink($file['path']);
        }
    }

    private function directory(): string
    {
        $dir = $this->storage->directory(self::PLUGIN).'/images';
        if (!is_dir($dir) && !mkdir($dir, 0o750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Dossier des images impossible à créer.');
        }

        return $dir;
    }
}
