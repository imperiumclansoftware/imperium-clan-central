<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class TranslationInput
{
    public function __construct(
        #[Assert\NotBlank, Assert\Regex('/^(core|[a-z0-9][a-z0-9-]{1,30}\.[a-z0-9][a-z0-9-]{1,30})$/')]
        public string $domain = '',
        #[Assert\NotBlank, Assert\Regex('/^[a-z]{2,3}(-[A-Z]{2})?$/')]
        public string $locale = '',
        #[Assert\NotBlank, Assert\Length(max: 2000)]
        public string $source = '',
        /** Vide : efface la traduction de l'instance (celle du paquet, s'il y en a une, reprend la main). */
        #[Assert\Length(max: 2000)]
        public string $translation = '',
    ) {
    }
}
