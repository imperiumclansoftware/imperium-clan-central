<?php

declare(strict_types=1);

namespace App\Message;

/** Ne transporte que l'identifiant : l'opération (type, plugin, version) est relue en base par le worker. */
final readonly class PluginOperationMessage
{
    public function __construct(
        public string $operationId,
    ) {
    }
}
