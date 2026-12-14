<?php

declare(strict_types=1);

namespace App\Plugin\Sdk\Files;

/** Élément d'un dossier (même forme que `UiFileEntry` d'ic-angular-uikit, sans le préfixe du fournisseur). */
final readonly class FileEntry
{
    public function __construct(
        public string $id,
        public string $name,
        public bool $folder,
        public ?string $mimeType = null,
        public ?int $size = null,
        public ?\DateTimeInterface $modifiedAt = null,
        public ?string $url = null,
        public ?string $thumbnailUrl = null,
        public ?int $width = null,
        public ?int $height = null,
    ) {
    }

    public static function folder(string $id, string $name, ?\DateTimeInterface $modifiedAt = null): self
    {
        return new self($id, $name, true, modifiedAt: $modifiedAt);
    }
}
