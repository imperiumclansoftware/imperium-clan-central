<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Entity\Permission;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RoleInput
{
    /** @param list<string> $permissions codes */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 80)]
        public string $name = '',
        #[Assert\Length(max: 300)]
        public string $description = '',
        #[Assert\Count(max: 500)]
        #[Assert\All([new Assert\Regex(Permission::CODE_PATTERN), new Assert\Length(max: 140)])]
        public array $permissions = [],
    ) {
    }
}
