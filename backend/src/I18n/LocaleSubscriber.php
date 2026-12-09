<?php

declare(strict_types=1);

namespace App\I18n;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Langue de chaque requête : celle choisie par l'utilisateur connecté (si encore proposée), sinon celle choisie
 * par le visiteur (cookie icc_locale, posé par le sélecteur de langue), sinon la meilleure langue du navigateur
 * parmi celles proposées, sinon la langue par défaut du site. Elle sert aussi aux messages de
 * validation de Symfony (Request::setLocale).
 */
final readonly class LocaleSubscriber implements EventSubscriberInterface
{
    public const string ATTRIBUTE = '_icc_locale';
    /** Choix d'un visiteur (préférence d'affichage, pas une donnée sensible) ; ignoré s'il n'est pas proposé. */
    public const string COOKIE = 'icc_locale';

    public function __construct(
        private TranslationProviders $providers,
        private Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Après le pare-feu (priorité 8) : l'utilisateur est connu.
        return [KernelEvents::REQUEST => ['onRequest', 4]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $provider = $this->providers->provider();
        $codes = array_column($provider->locales(), 'code');

        $user = $this->security->getUser();
        $cookie = $request->cookies->get(self::COOKIE);
        $locale = null;
        foreach ([$user instanceof User ? $user->getLocale() : null, \is_string($cookie) ? $cookie : null] as $chosen) {
            if (null !== $chosen && \in_array($chosen, $codes, true)) {
                $locale = $chosen;
                break;
            }
        }
        $locale ??= $request->getPreferredLanguage($codes) ?? $provider->defaultLocale();
        if (!\in_array($locale, $codes, true)) {
            $locale = $provider->defaultLocale();
        }

        $request->attributes->set(self::ATTRIBUTE, $locale);
        $request->setLocale($locale);
    }
}
