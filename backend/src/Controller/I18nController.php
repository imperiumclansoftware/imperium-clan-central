<?php

declare(strict_types=1);

namespace App\Controller;

use App\I18n\TranslationProviders;
use App\I18n\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Langue active, langues proposées, monnaie et traductions de l'interface (public : nécessaire dès la page de connexion).
 * Les catalogues ne contiennent que des textes d'interface, jamais de données.
 */
final class I18nController extends AbstractController
{
    public function __construct(
        private readonly TranslationProviders $providers,
        private readonly Translator $translator,
    ) {
    }

    #[Route('/api/i18n', name: 'api_i18n', methods: ['GET'])]
    public function catalog(): JsonResponse
    {
        $provider = $this->providers->provider();
        $locale = $this->translator->locale();

        $response = $this->json([
            'locale' => $locale,
            'sourceLocale' => 'fr',
            'defaultLocale' => $provider->defaultLocale(),
            'locales' => $provider->locales(),
            'currency' => $provider->currency(),
            'catalogs' => (object) ('fr' === $locale ? [] : $provider->catalogs($locale)),
        ]);
        $response->setPrivate();
        $response->headers->set('Vary', 'Cookie, Accept-Language');

        return $response;
    }
}
