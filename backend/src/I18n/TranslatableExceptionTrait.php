<?php

declare(strict_types=1);

namespace App\I18n;

/** Implémentation commune de TranslatableException (à utiliser dans une sous-classe d'exception). */
trait TranslatableExceptionTrait
{
    private string $source = '';
    /** @var array<string, string|int|float> */
    private array $parameters = [];

    /** @param array<string, string|int|float> $parameters remplacent {nom} dans le message */
    public function __construct(string $message, array $parameters = [], ?\Throwable $previous = null)
    {
        $this->source = $message;
        $this->parameters = $parameters;
        parent::__construct(Translator::interpolate($message, $parameters), 0, $previous);
    }

    public function sourceMessage(): string
    {
        return $this->source;
    }

    /** @return array<string, string|int|float> */
    public function messageParameters(): array
    {
        return $this->parameters;
    }
}
