<?php

declare(strict_types=1);

namespace Plugin\Imperium\Media\Service;

use App\Plugin\Storage\PluginStorage;
use Symfony\Component\Uid\Uuid;

/** Images des fiches (affiches, fonds) dans le stockage du plugin, hors de public/, nommées par UUID. */
final readonly class MediaFiles
{
    public const string PLUGIN = 'imperium.media';
    public const string NAME_PATTERN = '/^[0-9a-f-]{36}\.(jpg|png)$/';

    public function __construct(
        private PluginStorage $storage,
    ) {
    }

    /** Copie un fichier image (JPEG / PNG vérifié) ; renvoie son nom. */
    public function import(string $source): string
    {
        $head = (string) file_get_contents($source, false, null, 0, 8);
        $extension = match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($head, "\x89PNG") => 'png',
            default => throw new \RuntimeException('Image non prise en charge.'),
        };
        $name = Uuid::v4()->toRfc4122().'.'.$extension;
        $target = $this->directory().'/'.$name;
        if (!copy($source, $target.'.tmp') || !rename($target.'.tmp', $target)) {
            throw new \RuntimeException('Image impossible à enregistrer.');
        }
        chmod($target, 0o640);

        return $name;
    }

    /** Enregistre un contenu d'image (JPEG / PNG vérifié) ; renvoie son nom. */
    public function store(string $content): string
    {
        $extension = match (true) {
            str_starts_with($content, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($content, "\x89PNG") => 'png',
            default => throw new \RuntimeException('Image non prise en charge.'),
        };
        $name = Uuid::v4()->toRfc4122().'.'.$extension;
        $target = $this->directory().'/'.$name;
        if (false === file_put_contents($target.'.tmp', $content) || !rename($target.'.tmp', $target)) {
            throw new \RuntimeException('Image impossible à enregistrer.');
        }
        chmod($target, 0o640);

        return $name;
    }

    /** @return array{path: string, type: string}|null */
    public function find(?string $name): ?array
    {
        if (null === $name || 1 !== preg_match(self::NAME_PATTERN, $name)) {
            return null;
        }
        $path = $this->directory().'/'.$name;

        return is_file($path) ? ['path' => $path, 'type' => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg'] : null;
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
