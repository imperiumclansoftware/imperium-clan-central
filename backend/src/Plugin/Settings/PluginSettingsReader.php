<?php

declare(strict_types=1);

namespace App\Plugin\Settings;

/** Lecture des réglages d'un plugin (contrat stable pour les plugins ; implémentation : PluginSettings). */
interface PluginSettingsReader
{
    /** Valeur d'un réglage (défaut du manifeste si non saisi) ; null si inconnu ou vide. */
    public function get(string $pluginId, string $code): string|int|bool|null;
}
