<?php

declare(strict_types=1);

namespace App\Setup;

use App\I18n\TranslatableException;
use App\I18n\TranslatableExceptionTrait;

/** Refus de la création du premier administrateur (message source français, domaine « core »). */
final class SetupException extends \RuntimeException implements TranslatableException
{
    use TranslatableExceptionTrait;
}
