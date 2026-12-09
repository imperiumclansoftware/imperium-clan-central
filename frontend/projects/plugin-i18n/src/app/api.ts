import { HttpErrorResponse } from '@angular/common/http';
import { i18nKey } from 'icc-sdk';

/** Domaine de traduction et préfixe d'API du plugin (API montée par le cœur sous /api/ext/{id}). */
export const DOMAIN = 'imperium.i18n';
export const API = `/api/ext/${DOMAIN}`;
export const PERMISSIONS = {
  translate: `${DOMAIN}.translate`,
  configure: `${DOMAIN}.configure`,
  publish: `${DOMAIN}.publish`,
} as const;

export interface LocaleOption {
  readonly code: string;
  readonly label: string;
}

export interface DomainStats {
  readonly domain: string;
  readonly name: string;
  readonly version: string;
  readonly total: number;
  readonly translated: number;
  readonly missing: number;
}

export interface Overview {
  readonly sourceLocale: string;
  readonly locales: readonly LocaleOption[];
  readonly locale: string;
  readonly domains: readonly DomainStats[];
}

export type Origin = 'manual' | 'market' | 'package';

export interface StringItem {
  /** Domaine de la chaîne : « core » ou identifiant du plugin */
  readonly domain: string;
  readonly domainName?: string;
  readonly source: string;
  readonly translation: string;
  readonly packaged: string;
  readonly origin: Origin | null;
  readonly placeholders?: readonly string[];
  readonly updatedAt?: string | null;
  readonly updatedBy?: string | null;
}

export interface StringPage {
  readonly items: readonly StringItem[];
  readonly total: number;
  readonly page: number;
}

export interface Settings {
  readonly sourceLocale: string;
  readonly defaultLocale: string;
  readonly currency: string;
  readonly locales: readonly LocaleOption[];
}

export interface Pack {
  readonly domain: string;
  readonly name: string;
  readonly locale: string;
  readonly version: number;
  readonly count: number;
  readonly updatedAt: string | null;
}

export type ContributionStatus = 'pending' | 'accepted' | 'rejected';

export interface Contribution {
  readonly id: string;
  readonly domain: string;
  readonly name: string;
  readonly locale: string;
  readonly count: number;
  readonly status: ContributionStatus;
  readonly reason: string;
  readonly createdAt: string;
  readonly submittedBy: string | null;
}

export interface MarketOverview {
  readonly tokenConfigured: boolean;
  readonly error: string | null;
  readonly domains: readonly { readonly domain: string; readonly name: string }[];
  readonly locales: readonly LocaleOption[];
  readonly packs: readonly Pack[];
  readonly contributions: readonly Contribution[];
}

export const ORIGIN_LABELS: Record<Origin, string> = {
  manual: i18nKey('Saisie sur l’instance'),
  market: i18nKey('Importée du market'),
  package: i18nKey('Livrée avec le paquet'),
};

export const STATUS_LABELS: Record<ContributionStatus, string> = {
  pending: i18nKey('En modération'),
  accepted: i18nKey('Acceptée'),
  rejected: i18nKey('Refusée'),
};

/** Message d'erreur de l'API (déjà traduit par le serveur) ou message générique traduit. */
export function apiError(error: unknown, t: (source: string, params?: Record<string, string | number>) => string): string {
  if (error instanceof HttpErrorResponse) {
    const body: unknown = error.error;
    if (typeof body === 'object' && body !== null && typeof (body as { error?: unknown }).error === 'string') {
      return (body as { error: string }).error;
    }
    if (error.status === 422) {
      return t('Données invalides : vérifiez le formulaire.');
    }
    return t('Erreur {status}.', { status: error.status });
  }
  return t('Erreur inattendue.');
}
