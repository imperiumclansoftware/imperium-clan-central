<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/** Market choisi depuis l'interface : adresse et clés approuvées après le test de connexion. */
final readonly class MarketplaceSettingsInput
{
    /** @param array<string, string> $keys keyId → clé publique (base64) */
    public function __construct(
        #[Assert\Length(max: 255)]
        public string $url = '',
        #[Assert\Count(max: 10)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 100)])]
        public array $keys = [],
    ) {
    }
}
