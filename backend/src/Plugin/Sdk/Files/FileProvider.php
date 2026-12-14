<?php

declare(strict_types=1);

namespace App\Plugin\Sdk\Files;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Fichiers qu'un plugin publie dans le gestionnaire de fichiers (cœur ≥ 0.1.9, ADR 0013). Un plugin implémente cette
 * interface dans une classe de backend/src : l'autoconfiguration l'enregistre (étiquette `icc.file_provider`) et le
 * plugin « Fichiers » l'affiche comme un dossier racine.
 *
 * Identifiants : opaques, propres au fournisseur (jamais un chemin du disque fourni par le client) ; `null` désigne
 * la racine du fournisseur. Le fournisseur vérifie lui-même les droits du membre connecté à chaque appel et lève
 * FileException (message déjà traduit) en cas de refus. Les adresses des fichiers (`url`, `thumbnailUrl`) pointent
 * vers ses propres routes, qui revérifient les droits.
 */
#[AutoconfigureTag(self::TAG)]
interface FileProvider
{
    public const string TAG = 'icc.file_provider';

    /** Préfixe des identifiants (`[a-z][a-z0-9-]{1,30}`), unique sur l'instance. */
    public function key(): string;

    /** Nom du dossier racine, traduit dans la langue du membre. */
    public function label(): string;

    /** Le membre connecté peut parcourir ces fichiers (sinon le dossier racine est masqué). */
    public function canView(): bool;

    /** Contenu d'un dossier (`null` : racine du fournisseur) ; `path` ne contient que les dossiers sous cette racine. */
    public function list(?string $folder): FileListing;

    /**
     * Fichier envoyé dans un dossier (type et taille vérifiés par le fournisseur). FileException si le dossier
     * n'accepte pas d'envoi ou si le fichier est refusé.
     */
    public function upload(?string $folder, UploadedFile $file): FileEntry;

    /**
     * Supprime des éléments (tous du même fournisseur). FileException si l'un d'eux ne peut pas l'être : rien n'est
     * alors supprimé.
     *
     * @param list<string> $ids
     */
    public function remove(array $ids): void;
}
