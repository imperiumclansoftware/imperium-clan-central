<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Controller;

use App\I18n\TranslationProviderInterface;
use Plugin\Imperium\I18n\Catalog\TranslationStore;
use Plugin\Imperium\I18n\Dto\SettingsInput;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Langues proposées (liste libre), langue par défaut et monnaie. */
final class SettingsController extends AbstractController
{
    use I18nApi;

    public function __construct(
        private readonly TranslationStore $store,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
    ) {
    }

    #[Route('/settings', name: 'settings', methods: ['GET'])]
    #[IsGranted('imperium.i18n.configure')]
    public function show(): JsonResponse
    {
        return $this->json($this->output());
    }

    #[Route('/settings', name: 'settings_save', methods: ['PUT'])]
    #[IsGranted('imperium.i18n.configure')]
    public function save(#[MapRequestPayload] SettingsInput $input): JsonResponse
    {
        $locales = [];
        foreach ($input->locales as $locale) {
            $code = \is_string($locale['code'] ?? null) ? $locale['code'] : '';
            $label = \is_string($locale['label'] ?? null) ? trim($locale['label']) : '';
            if (isset($locales[$code])) {
                return $this->error('Langue en double : {code}.', Response::HTTP_UNPROCESSABLE_ENTITY, ['code' => $code]);
            }
            $locales[$code] = ['code' => $code, 'label' => '' !== $label ? $label : $code];
        }
        if (!isset($locales[TranslationProviderInterface::SOURCE_LOCALE])) {
            return $this->error('Le français, langue source, reste toujours proposé.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!isset($locales[$input->defaultLocale])) {
            return $this->error('La langue par défaut doit faire partie des langues proposées.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!self::currencyExists($input->currency)) {
            return $this->error('Monnaie inconnue : code ISO 4217 attendu (ex. EUR).', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->store->settings()->update($input->defaultLocale, $input->currency, array_values($locales));
        $this->store->commit();
        $this->audit->info('Réglages de traduction modifiés.', ['locales' => array_keys($locales), 'default' => $input->defaultLocale, 'currency' => $input->currency]);

        return $this->json($this->output());
    }

    /** @return array<string, mixed> */
    private function output(): array
    {
        $settings = $this->store->settings();

        return [
            'sourceLocale' => TranslationProviderInterface::SOURCE_LOCALE,
            'defaultLocale' => $settings->getDefaultLocale(),
            'currency' => $settings->getCurrency(),
            'locales' => $settings->getLocales(),
        ];
    }

    private static function currencyExists(string $code): bool
    {
        $bundle = \ResourceBundle::create('en', 'ICUDATA-curr');
        $currencies = $bundle?->get('Currencies');

        return $currencies instanceof \ResourceBundle ? null !== $currencies->get($code) : 1 === preg_match('/^[A-Z]{3}$/', $code);
    }
}
