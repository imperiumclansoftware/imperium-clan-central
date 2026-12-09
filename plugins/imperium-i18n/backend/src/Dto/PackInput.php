<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PackInput
{
    public function __construct(
        #[Assert\NotBlank, Assert\Regex('/^(core|[a-z0-9][a-z0-9-]{1,30}\.[a-z0-9][a-z0-9-]{1,30})$/')]
        public string $domain = '',
        #[Assert\NotBlank, Assert\Regex('/^[a-z]{2,3}(-[A-Z]{2})?$/')]
        public string $locale = '',
    ) {
    }
}
