/*
 * SDK d'Imperium Clan Central, partagé en singleton entre l'hôte et les plugins (Native Federation).
 * Traduction des chaînes (domaine par plugin), dates, monnaies et nombres selon la langue active.
 */
export { I18N_DOMAIN, I18n, LOCALE_COOKIE, i18nKey, interpolate, provideI18nDomain } from './lib/i18n';
export type { DateStyle, LocaleOption } from './lib/i18n';
export { IccCurrencyPipe, IccDatePipe, IccNumberPipe, TranslatePipe } from './lib/pipes';
export { IccPlugins } from './lib/plugins';
export type { IccActivePlugin } from './lib/plugins';
export { TmdbClient } from './lib/tmdb';
export type { TmdbDetail, TmdbGenre, TmdbImageSize, TmdbMedia, TmdbPage, TmdbResult, TmdbStatus } from './lib/tmdb';
