<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UserCreateInput
{
    /** @param list<string> $roleIds */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public string $email = '',
        #[Assert\Length(max: 80)]
        public string $displayName = '',
        #[Assert\NotBlank]
        #[Assert\Length(min: 12, max: 4096)]
        #[Assert\PasswordStrength]
        #[Assert\NotCompromisedPassword(skipOnError: true)]
        public string $password = '',
        #[Assert\Count(max: 20)]
        #[Assert\All([new Assert\Uuid()])]
        public array $roleIds = [],
    ) {
    }
}
