<?php

declare(strict_types=1);

namespace App\Plugin;

use App\I18n\TranslatableException;
use App\I18n\TranslatableExceptionTrait;

/** Paquet, manifeste ou registre refusé. Le message est destiné à l'administrateur : il ne contient aucun secret. */
final class InvalidPluginException extends \RuntimeException implements TranslatableException
{
    use TranslatableExceptionTrait;
}
