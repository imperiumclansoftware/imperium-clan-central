<?php

declare(strict_types=1);

namespace App\Tests\Unit\I18n;

use App\Entity\User;
use App\I18n\LocaleSubscriber;
use App\I18n\TranslationProviderInterface;
use App\I18n\TranslationProviders;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/** Ordre de choix de la langue : compte, puis cookie du visiteur, puis navigateur, puis langue par défaut. */
final class LocaleSubscriberTest extends TestCase
{
    public function testVisitorCookieWinsOverBrowserLanguage(): void
    {
        self::assertSame('en', $this->localeFor(null, 'en', 'de-DE,de;q=0.9'));
    }

    public function testBrowserLanguageIsUsedWithoutChoice(): void
    {
        self::assertSame('de', $this->localeFor(null, null, 'de-DE,de;q=0.9'));
    }

    public function testUnknownCookieIsIgnored(): void
    {
        self::assertSame('fr', $this->localeFor(null, 'xx', 'ja'));
    }

    public function testAccountChoiceWinsOverCookie(): void
    {
        $user = $this->createStub(User::class);
        $user->method('getLocale')->willReturn('de');

        self::assertSame('de', $this->localeFor($user, 'en', 'en'));
    }

    private function localeFor(?User $user, ?string $cookie, ?string $acceptLanguage): string
    {
        $provider = new class implements TranslationProviderInterface {
            public function locales(): array
            {
                return [['code' => 'fr', 'label' => 'Français'], ['code' => 'en', 'label' => 'English'], ['code' => 'de', 'label' => 'Deutsch']];
            }

            public function defaultLocale(): string
            {
                return 'fr';
            }

            public function currency(): string
            {
                return 'EUR';
            }

            public function catalogs(string $locale): array
            {
                return [];
            }
        };
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        $request = Request::create('/api/i18n', cookies: null !== $cookie ? [LocaleSubscriber::COOKIE => $cookie] : []);
        if (null !== $acceptLanguage) {
            $request->headers->set('Accept-Language', $acceptLanguage);
        }
        $kernel = $this->createStub(HttpKernelInterface::class);
        (new LocaleSubscriber(new TranslationProviders([$provider]), $security))
            ->onRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));

        $locale = $request->attributes->get(LocaleSubscriber::ATTRIBUTE);
        self::assertIsString($locale);

        return $locale;
    }
}
