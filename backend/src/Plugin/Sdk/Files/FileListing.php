<?php

declare(strict_types=1);

namespace App\Plugin\Sdk\Files;

/**
 * Contenu d'un dossier : éléments, chemin depuis la racine du fournisseur (dossier courant compris, racine exclue) et
 * actions permises dans ce dossier au membre connecté (`upload`, `remove`).
 */
final readonly class FileListing
{
    /**
     * @param list<FileEntry>                       $items
     * @param list<array{id: string, name: string}> $path
     */
    public function __construct(
        public array $items,
        public array $path = [],
        public bool $canUpload = false,
        public bool $canRemove = false,
        /** Types acceptés à l'envoi (`image/jpeg,image/png`…), si `canUpload`. */
        public ?string $accept = null,
    ) {
    }
}
