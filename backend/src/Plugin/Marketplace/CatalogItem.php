<?php

declare(strict_types=1);

namespace App\Plugin\Marketplace;

/** Plugin du catalogue, après validation de la réponse du market. */
final readonly class CatalogItem
{
    public function __construct(
        public string $id,
        public string $name,
        public string $vendor,
        public string $summary,
        public string $latestVersion,
        /** feature, service ou admin (absent des anciens markets : feature) */
        public string $type = 'feature',
        /** @var array<string, string> plugins requis par la dernière version : identifiant → contrainte */
        public array $dependencies = [],
    ) {
    }
}
