<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SettingsInput
{
    /** @param list<array{code?: mixed, label?: mixed}> $locales */
    public function __construct(
        #[Assert\NotBlank, Assert\Regex('/^[a-z]{2,3}(-[A-Z]{2})?$/')]
        public string $defaultLocale = 'fr',
        #[Assert\NotBlank, Assert\Regex('/^[A-Z]{3}$/')]
        public string $currency = 'EUR',
        #[Assert\Count(min: 1, max: 30)]
        #[Assert\All([new Assert\Collection([
            'code' => [new Assert\NotBlank(), new Assert\Regex('/^[a-z]{2,3}(-[A-Z]{2})?$/')],
            'label' => [new Assert\NotBlank(), new Assert\Length(max: 40)],
        ])])]
        public array $locales = [],
    ) {
    }
}
