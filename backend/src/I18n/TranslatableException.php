<?php

declare(strict_types=1);

namespace App\I18n;

/**
 * Exception dont le message est destiné à un utilisateur : texte source (français) + paramètres nommés,
 * traduit au moment de la réponse par App\I18n\Translator. getMessage() renvoie le texte français interpolé.
 */
interface TranslatableException extends \Throwable
{
    public function sourceMessage(): string;

    /** @return array<string, string|int|float> */
    public function messageParameters(): array;
}
