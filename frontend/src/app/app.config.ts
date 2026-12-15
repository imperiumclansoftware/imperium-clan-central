import { ApplicationConfig, inject, provideAppInitializer, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideHttpClient, withFetch, withInterceptors, withXsrfConfiguration } from '@angular/common/http';
import { TitleStrategy, provideRouter, withComponentInputBinding, withNavigationErrorHandler } from '@angular/router';
import { provideUiIcons, provideUiKit } from 'ic-angular-uikit';
import { I18n } from 'icc-sdk';
import { firstValueFrom } from 'rxjs';
import { baseRoutes } from './app.routes';
import { apiInterceptor } from './core/api.interceptor';
import { AuthService } from './core/auth.service';
import { APP_ICONS, LEGACY_ICONS } from './core/icons';
import { sessionLoader } from './core/session';
import { SiteService } from './core/site.service';
import { SiteTitleStrategy } from './core/site-title.strategy';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(
      baseRoutes,
      withComponentInputBinding(),
      withNavigationErrorHandler((e) => console.error('[router] Navigation impossible', e.url, e.error)),
    ),
    { provide: TitleStrategy, useClass: SiteTitleStrategy },
    provideHttpClient(
      withFetch(),
      // CSRF « double submit » : HttpClient recopie le cookie XSRF-TOKEN posé par Symfony
      // dans l'en-tête X-XSRF-TOKEN sur les requêtes POST/PUT/PATCH/DELETE same-origin.
      withXsrfConfiguration({ cookieName: 'XSRF-TOKEN', headerName: 'X-XSRF-TOKEN' }),
      withInterceptors([apiInterceptor]),
    ),
    // Le thème vient du serveur (défaut du site ou choix de l'utilisateur) : pas de mémorisation locale.
    provideUiKit({
      defaultTheme: 'imperium-dark',
      themes: ['imperium-dark', 'light', 'dark', 'system', 'season-light', 'season-dark'],
      storageKey: null,
    }),
    provideUiIcons([APP_ICONS, LEGACY_ICONS], { defaultSet: 'fa' }),
    // Avant la première navigation : réglages du site, session, routes des plugins et menus
    // (un rafraîchissement sur /p/{id} ou /admin/… doit fonctionner).
    provideAppInitializer(async () => {
      const site = inject(SiteService);
      const auth = inject(AuthService);
      const i18n = inject(I18n);
      const session = sessionLoader();
      const [, user] = await Promise.all([site.load(), firstValueFrom(auth.refresh())]);
      // Langue : celle de l'utilisateur connecté, sinon celle du navigateur ou du site.
      await Promise.all([i18n.load(), user ? session.load() : Promise.resolve()]);
    }),
  ],
};
