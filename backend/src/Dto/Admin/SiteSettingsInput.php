<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Settings\Themes;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SiteSettingsInput
{
    /** @param list<string> $availableThemes */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 80)]
        public string $siteName = '',
        #[Assert\Choice(callback: [self::class, 'themes'])]
        public string $defaultTheme = '',
        #[Assert\Count(min: 1, max: 10)]
        #[Assert\All([new Assert\Choice(callback: [self::class, 'themes'])])]
        public array $availableThemes = [],
    ) {
    }

    /** @return list<string> */
    public static function themes(): array
    {
        return array_keys(Themes::ALL);
    }
}
