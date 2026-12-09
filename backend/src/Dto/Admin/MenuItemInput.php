<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Entity\MenuItemKind;
use App\Entity\MenuPosition;
use App\Entity\Permission;
use App\Menu\CorePages;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class MenuItemInput
{
    public function __construct(
        #[Assert\NotNull]
        public ?MenuPosition $position = null,
        #[Assert\NotBlank]
        #[Assert\Length(max: 60)]
        public string $label = '',
        #[Assert\NotNull]
        public ?MenuItemKind $kind = null,
        #[Assert\NotBlank]
        #[Assert\Length(max: 300)]
        public string $target = '',
        #[Assert\Choice(choices: CorePages::ICONS)]
        public ?string $icon = null,
        #[Assert\Regex(Permission::CODE_PATTERN)]
        #[Assert\Length(max: 140)]
        public ?string $permission = null,
        public bool $enabled = true,
    ) {
    }
}
