<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\PluginOperation;

final readonly class PluginOperationOutput
{
    public function __construct(
        public string $id,
        public string $type,
        public string $pluginId,
        public ?string $targetVersion,
        public string $status,
        public ?string $resultVersion,
        public ?string $error,
        public ?string $requestedBy,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $finishedAt,
    ) {
    }

    /** @param (\Closure(string, array<string, string|int|float>): string)|null $translate */
    public static function fromEntity(PluginOperation $operation, ?\Closure $translate = null): self
    {
        $error = $operation->getError();
        if (null !== $error && null !== $translate) {
            $error = $translate($error, $operation->getErrorParameters());
        }

        return new self(
            (string) $operation->getId(),
            $operation->getType()->value,
            $operation->getPluginId(),
            $operation->getTargetVersion(),
            $operation->getStatus()->value,
            $operation->getResultVersion(),
            $error,
            $operation->getRequestedBy()?->getEmail(),
            $operation->getCreatedAt(),
            $operation->getFinishedAt(),
        );
    }
}
