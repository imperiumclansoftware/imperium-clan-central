<?php

declare(strict_types=1);

namespace App\Entity;

enum PluginOperationType: string
{
    case Install = 'install';
    case Update = 'update';
    case Enable = 'enable';
    case Disable = 'disable';
    case Uninstall = 'uninstall';
}
