import { HttpClient } from '@angular/common/http';
import { Injectable, InjectionToken, Provider, computed, inject, signal } from '@angular/core';
import { catchError, firstValueFrom, of } from 'rxjs';

/** Domaine de traduction : « core » pour le cœur, l'identifiant du plugin sinon (fourni par ses routes). */
export const I18N_DOMAIN = new InjectionToken<string>('I18N_DOMAIN');

/** À placer dans les `providers` des routes d'un plugin : ses textes sont cherchés dans son domaine. */
export function provideI18nDomain(domain: string): Provider {
  return { provide: I18N_DOMAIN, useValue: domain };
}

/**
 * Marque un texte source (français) défini hors d'un gabarit (constante, colonne de tableau…) : il est relevé
 * par l'outil d'extraction des chaînes et traduit à l'affichage (`| t`, `i18n.t()`).
 */
export function i18nKey<T extends string>(source: T): T {
  return source;
}

/** Cookie de la langue choisie (lu par App\\I18n\\LocaleSubscriber). */
export const LOCALE_COOKIE = 'icc_locale';

export interface LocaleOption {
  readonly code: string;
  readonly label: string;
}

interface I18nState {
  readonly locale: string;
  readonly sourceLocale: string;
  readonly defaultLocale: string;
  readonly locales: readonly LocaleOption[];
  readonly currency: string;
  readonly catalogs: Readonly<Record<string, Readonly<Record<string, string>>>>;
}

const SOURCE: I18nState = {
  locale: 'fr',
  sourceLocale: 'fr',
  defaultLocale: 'fr',
  locales: [{ code: 'fr', label: 'Français' }],
  currency: 'EUR',
  catalogs: {},
};

/**
 * Langue active, traductions et formats (GET /api/i18n). Sans plugin de traduction : français, euro, textes sources.
 * Une seule instance pour l'hôte et tous les plugins (partage Native Federation en singleton).
 */
@Injectable({ providedIn: 'root' })
export class I18n {
  private readonly http = inject(HttpClient);
  private readonly state = signal<I18nState>(SOURCE);

  readonly locale = computed(() => this.state().locale);
  readonly locales = computed(() => this.state().locales);
  readonly defaultLocale = computed(() => this.state().defaultLocale);
  readonly currency = computed(() => this.state().currency);

  /** Recharge la langue et les catalogues (au démarrage, à la connexion, après un changement de langue). */
  async load(): Promise<void> {
    const state = await firstValueFrom(this.http.get<I18nState>('/api/i18n').pipe(catchError(() => of(SOURCE))));
    this.state.set({ ...SOURCE, ...state, catalogs: Array.isArray(state.catalogs) ? {} : state.catalogs });
    document.documentElement.lang = state.locale;
  }

  /**
   * Mémorise la langue choisie dans ce navigateur (cookie lu par le serveur, valable aussi hors connexion).
   * '' = revenir à la langue du navigateur ou du site. Recharger ensuite la page pour l'appliquer partout.
   */
  rememberLocale(code: string): void {
    const value = /^[a-z]{2,3}(-[A-Z]{2})?$/.test(code) ? code : '';
    const secure = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = value === ''
      ? `${LOCALE_COOKIE}=; Max-Age=0; Path=/; SameSite=Lax${secure}`
      : `${LOCALE_COOKIE}=${value}; Max-Age=31536000; Path=/; SameSite=Lax${secure}`;
  }

  /** Texte traduit (ou texte source), paramètres {nom} remplacés. */
  t(source: string, params?: Readonly<Record<string, string | number>>, domain = 'core'): string {
    const translated = this.state().catalogs[domain]?.[source];
    return interpolate(translated !== undefined && translated !== '' ? translated : source, params);
  }

  /**
   * Traducteur lié à un domaine, pour le code TypeScript d'un plugin :
   * `private readonly t = inject(I18n).scope('editeur.plugin');` puis `this.t('Texte {n}', { n })`.
   */
  scope(domain: string): (source: string, params?: Readonly<Record<string, string | number>>) => string {
    return (source, params) => this.t(source, params, domain);
  }

  date(value: string | number | Date | null | undefined, style: DateStyle = 'medium'): string {
    if (value === null || value === undefined || value === '') {
      return '';
    }
    const date = value instanceof Date ? value : new Date(value);
    return Number.isNaN(date.getTime()) ? '' : new Intl.DateTimeFormat(this.locale(), DATE_STYLES[style]).format(date);
  }

  currencyAmount(value: number | null | undefined, currency?: string): string {
    if (value === null || value === undefined || Number.isNaN(value)) {
      return '';
    }
    return new Intl.NumberFormat(this.locale(), { style: 'currency', currency: currency ?? this.currency() }).format(value);
  }

  number(value: number | null | undefined, options?: Intl.NumberFormatOptions): string {
    return value === null || value === undefined || Number.isNaN(value) ? '' : new Intl.NumberFormat(this.locale(), options).format(value);
  }
}

export type DateStyle = 'short' | 'medium' | 'long' | 'date' | 'shortDate' | 'time';

const DATE_STYLES: Record<DateStyle, Intl.DateTimeFormatOptions> = {
  short: { dateStyle: 'short', timeStyle: 'short' },
  medium: { dateStyle: 'short', timeStyle: 'medium' },
  long: { dateStyle: 'long', timeStyle: 'short' },
  date: { dateStyle: 'long' },
  shortDate: { dateStyle: 'short' },
  time: { timeStyle: 'short' },
};

export function interpolate(text: string, params?: Readonly<Record<string, string | number>>): string {
  return params ? text.replace(/\{(\w+)\}/g, (match, name: string) => (name in params ? String(params[name]) : match)) : text;
}
