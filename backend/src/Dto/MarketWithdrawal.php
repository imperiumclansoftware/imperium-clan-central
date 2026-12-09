<?php

declare(strict_types=1);

namespace App\Dto;

/** Plugin installé retiré du market par ses administrateurs (motif fourni par le market, affiché tel quel). */
final readonly class MarketWithdrawal
{
    public function __construct(
        /** « plugin » : tout le plugin ; « version » : seulement la version installée */
        public string $scope,
        public string $reason,
    ) {
    }

    /** @param array{disabled: bool, reason: string, disabledReleases: array<string, string>}|null $status */
    public static function of(?array $status, string $installedVersion): ?self
    {
        if (null === $status) {
            return null;
        }
        if ($status['disabled']) {
            return new self('plugin', $status['reason']);
        }
        if (isset($status['disabledReleases'][$installedVersion])) {
            return new self('version', $status['disabledReleases'][$installedVersion]);
        }

        return null;
    }
}
