<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\PluginOperationType;
use App\Plugin\Manifest\PluginManifest;
use Symfony\Component\Validator\Constraints as Assert;

/** Demande d'opération sur un plugin. Seuls ces trois champs sont lus : tout autre champ est ignoré. */
final readonly class PluginOperationInput
{
    public function __construct(
        #[Assert\NotNull]
        public ?PluginOperationType $type = null,
        #[Assert\NotBlank]
        #[Assert\Length(max: 64)]
        #[Assert\Regex(PluginManifest::ID_PATTERN)]
        public string $pluginId = '',
        #[Assert\Length(max: 32)]
        #[Assert\Regex(PluginManifest::VERSION_PATTERN)]
        public ?string $version = null,
    ) {
    }
}
