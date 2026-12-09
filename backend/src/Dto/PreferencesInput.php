<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PreferencesInput
{
    public function __construct(
        /** null = thème par défaut du site */
        #[Assert\Length(max: 32)]
        public ?string $theme = null,
        #[Assert\Length(max: 80)]
        public ?string $displayName = null,
        /** null = inchangée ; '' = langue du navigateur ou du site ; sinon une langue proposée */
        #[Assert\Length(max: 16)]
        public ?string $locale = null,
    ) {
    }
}
