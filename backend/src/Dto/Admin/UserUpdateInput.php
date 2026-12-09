<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UserUpdateInput
{
    /** @param list<string> $roleIds */
    public function __construct(
        #[Assert\Length(max: 80)]
        public string $displayName = '',
        public bool $enabled = true,
        #[Assert\Count(max: 20)]
        #[Assert\All([new Assert\Uuid()])]
        public array $roleIds = [],
    ) {
    }
}
