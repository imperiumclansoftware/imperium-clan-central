<?php

declare(strict_types=1);

namespace App\Controller;

use App\I18n\TranslatableException;
use App\I18n\Translator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Réponse d'erreur JSON `{ "error": "…" }` traduite dans la langue de la requête.
 * Le texte source (français) doit être littéral à l'appel : il est relevé par l'outil d'extraction des chaînes.
 * Un contrôleur de plugin redéfinit translationDomain() (identifiant du plugin) : ses messages sont rangés dans son domaine.
 */
trait ApiErrors
{
    private Translator $translator;

    #[Required]
    public function setTranslator(Translator $translator): void
    {
        $this->translator = $translator;
    }

    /** @param array<string, string|int|float> $parameters */
    protected function error(string|TranslatableException $message, int $status, array $parameters = []): JsonResponse
    {
        $text = $message instanceof TranslatableException
            // Une exception du cœur garde le domaine « core », même levée dans un contrôleur de plugin.
            ? $this->translator->exception($message, str_starts_with($message::class, 'App\\') ? 'core' : $this->translationDomain())
            : $this->translator->trans($message, $parameters, $this->translationDomain());

        return new JsonResponse(['error' => $text], $status);
    }

    /** @param array<string, string|int|float> $parameters */
    protected function trans(string $source, array $parameters = [], ?string $domain = null): string
    {
        return $this->translator->trans($source, $parameters, $domain ?? $this->translationDomain());
    }

    protected function translationDomain(): string
    {
        return 'core';
    }
}
