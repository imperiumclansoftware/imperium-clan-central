<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n;

use App\Plugin\Sdk\AbstractPlugin;

/**
 * Traduction de l'interface et des messages de l'API : langues proposées, formats (dates, monnaie),
 * chaînes du cœur et des plugins traduisibles depuis l'Administration et partageables via le market.
 * Le fournisseur Catalog\CatalogProvider remplace le fournisseur minimal du cœur (tag icc.translation_provider).
 */
final class I18nPlugin extends AbstractPlugin
{
}
