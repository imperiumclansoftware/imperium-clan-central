<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PasswordInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(min: 12, max: 4096)]
        #[Assert\PasswordStrength]
        #[Assert\NotCompromisedPassword(skipOnError: true)]
        public string $password = '',
    ) {
    }
}
