<?php

declare(strict_types=1);

namespace App\Mail;

use App\I18n\TranslatableException;
use App\I18n\TranslatableExceptionTrait;

final class MailerException extends \RuntimeException implements TranslatableException
{
    use TranslatableExceptionTrait;
}
