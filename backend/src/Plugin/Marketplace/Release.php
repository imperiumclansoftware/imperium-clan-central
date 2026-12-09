<?php

declare(strict_types=1);

namespace App\Plugin\Marketplace;

/** Version publiée d'un plugin. Les champs d'intégrité ne sont présents que sur le détail d'une version. */
final readonly class Release
{
    public function __construct(
        public string $pluginId,
        public string $version,
        public string $coreConstraint,
        public ?\DateTimeImmutable $publishedAt,
        public ?string $changelog = null,
        public ?int $size = null,
        public ?string $sha256 = null,
        public ?string $keyId = null,
        public ?string $signature = null,
        public ?string $downloadUrl = null,
        /** @var array<string, string> plugins requis : identifiant → contrainte (absent des anciens markets : aucun) */
        public array $dependencies = [],
    ) {
    }
}
