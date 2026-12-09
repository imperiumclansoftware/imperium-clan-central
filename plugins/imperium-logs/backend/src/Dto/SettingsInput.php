<?php

declare(strict_types=1);

namespace Plugin\Imperium\Logs\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SettingsInput
{
    /**
     * @param list<string> $excludedChannels
     * @param list<string> $quietChannels
     */
    public function __construct(
        #[Assert\Choice(choices: ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'])]
        public string $minLevel = 'info',
        #[Assert\Range(min: 1, max: 365)]
        public int $retentionDays = 30,
        #[Assert\Count(max: 50)]
        #[Assert\All([new Assert\Regex('/^[a-z][a-z0-9_.-]{0,63}$/')])]
        public array $excludedChannels = [],
        #[Assert\Count(max: 50)]
        #[Assert\All([new Assert\Regex('/^[a-z][a-z0-9_.-]{0,63}$/')])]
        public array $quietChannels = [],
    ) {
    }
}
