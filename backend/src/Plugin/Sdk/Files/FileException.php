<?php

declare(strict_types=1);

namespace App\Plugin\Sdk\Files;

/** Refus ou erreur d'un fournisseur de fichiers : message déjà traduit pour le membre, statut HTTP de la réponse. */
final class FileException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
