<?php

declare(strict_types=1);

namespace Plugin\Imperium\Logs\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PurgeInput
{
    public function __construct(
        /** Supprime les entrées antérieures à cette date (ISO 8601) ; null = toutes. */
        #[Assert\DateTime(format: \DATE_ATOM)]
        public ?string $before = null,
    ) {
    }
}
