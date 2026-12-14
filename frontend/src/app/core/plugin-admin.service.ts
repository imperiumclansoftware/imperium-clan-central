import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { i18nKey } from 'icc-sdk';
import { Observable, filter, interval, startWith, switchMap, take, timeout } from 'rxjs';
import type { MarketChoice, MarketProbe } from '../features/marketplace/marketplace-picker';

export type PluginKind = 'feature' | 'service' | 'admin';

export const PLUGIN_KIND_LABELS: Record<PluginKind, string> = {
  feature: i18nKey('Fonctionnalité'),
  service: i18nKey('Service'),
  admin: i18nKey('Administration'),
};

export interface CatalogItem {
  readonly id: string;
  readonly name: string;
  readonly vendor: string;
  readonly summary: string;
  readonly latestVersion: string;
  readonly type: PluginKind;
  readonly installedVersion: string | null;
  /** Plugins requis par la dernière version : identifiant → contrainte (installés automatiquement s'ils manquent). */
  readonly dependencies?: Readonly<Record<string, string>>;
}

/** Plugin requis par un plugin installé, et son état sur cette instance. */
export interface PluginDependency {
  readonly id: string;
  readonly name: string;
  readonly constraint: string;
  readonly installedVersion: string | null;
  /** Requis : installé, activé et compatible. Facultatif : absent, désactivé ou compatible. */
  readonly satisfied: boolean;
  /** Dépendance facultative (ADR 0012) : jamais installée automatiquement. */
  readonly optional: boolean;
  /** Facultative : activée et compatible, donc utilisée. */
  readonly active: boolean;
}

export interface CatalogPage {
  readonly items: readonly CatalogItem[];
  readonly page: number;
  readonly total: number;
}

export interface InstalledPlugin {
  readonly id: string;
  readonly name: string;
  readonly vendor: string;
  readonly version: string;
  readonly description: string;
  readonly enabled: boolean;
  readonly hasFrontend: boolean;
  readonly type: PluginKind;
  readonly installedAt: string;
  readonly updatedAt: string;
  /** Le plugin déclare des réglages (bouton « Réglages »). */
  readonly hasSettings: boolean;
  readonly settingsComplete: boolean;
  /** Retrait décidé par le market (plugin entier ou version installée) ; le plugin reste actif ici. */
  readonly withdrawn: { readonly scope: 'plugin' | 'version'; readonly reason: string } | null;
  readonly dependencies: readonly PluginDependency[];
  /** Plugins installés qui requièrent celui-ci (désactivation / désinstallation refusées tant qu'ils sont là). */
  readonly dependents: readonly { readonly id: string; readonly name: string; readonly enabled: boolean }[];
}

export type PluginSettingType = 'text' | 'secret' | 'url' | 'integer' | 'boolean' | 'choice';

/** Réglage déclaré par un plugin (libellés déjà traduits) et sa valeur ; un secret n'est jamais renvoyé (isSet seulement). */
export interface PluginSettingField {
  readonly code: string;
  readonly label: string;
  readonly description?: string;
  readonly type: PluginSettingType;
  readonly required?: boolean;
  readonly default?: string | number | boolean;
  readonly choices?: readonly { readonly value: string; readonly label: string }[];
  readonly min?: number;
  readonly max?: number;
  readonly maxLength?: number;
  readonly value: string | number | boolean | null;
  readonly isSet: boolean;
  readonly updatedAt: string | null;
}

export interface PluginSettingsState {
  readonly settings: readonly PluginSettingField[];
  readonly complete: boolean;
}

export type PluginOperationType = 'install' | 'update' | 'enable' | 'disable' | 'uninstall';

export interface PluginOperation {
  readonly id: string;
  readonly type: PluginOperationType;
  readonly pluginId: string;
  readonly targetVersion: string | null;
  readonly status: 'pending' | 'running' | 'succeeded' | 'failed';
  readonly resultVersion: string | null;
  readonly error: string | null;
  readonly requestedBy: string | null;
  readonly createdAt: string;
  readonly finishedAt: string | null;
}

/** Market utilisé par l'instance : adresse (imposée par le serveur ou choisie) et clés approuvées depuis l'interface. */
export interface MarketplaceSettings {
  readonly url: string | null;
  readonly locked: boolean;
  readonly keys: Readonly<Record<string, string>>;
}

/** API d'administration des plugins (réservée à ROLE_ADMIN côté serveur). */
@Injectable({ providedIn: 'root' })
export class PluginAdminService {
  private readonly http = inject(HttpClient);

  marketplaceSettings(): Observable<MarketplaceSettings> {
    return this.http.get<MarketplaceSettings>('/api/admin/marketplace/settings');
  }

  testMarketplace(url: string): Observable<MarketProbe> {
    return this.http.post<MarketProbe>('/api/admin/marketplace/test', { url });
  }

  saveMarketplace(choice: MarketChoice): Observable<MarketplaceSettings> {
    return this.http.put<MarketplaceSettings>('/api/admin/marketplace/settings', choice);
  }

  catalog(query: string, page = 1): Observable<CatalogPage> {
    const params = new HttpParams().set('q', query).set('page', page);
    return this.http.get<CatalogPage>('/api/admin/marketplace/plugins', { params });
  }

  settings(pluginId: string): Observable<PluginSettingsState> {
    return this.http.get<PluginSettingsState>(`/api/admin/plugins/${encodeURIComponent(pluginId)}/settings`);
  }

  /** Secret : '' = inchangé, null = effacé. */
  saveSettings(pluginId: string, values: Record<string, string | number | boolean | null>): Observable<PluginSettingsState> {
    return this.http.put<PluginSettingsState>(`/api/admin/plugins/${encodeURIComponent(pluginId)}/settings`, { values });
  }

  installed(): Observable<InstalledPlugin[]> {
    return this.http.get<InstalledPlugin[]>('/api/admin/plugins');
  }

  operations(): Observable<PluginOperation[]> {
    return this.http.get<PluginOperation[]>('/api/admin/plugin-operations', { params: { limit: 20 } });
  }

  request(type: PluginOperationType, pluginId: string, version?: string): Observable<PluginOperation> {
    return this.http.post<PluginOperation>('/api/admin/plugin-operations', { type, pluginId, version });
  }

  /** Suit une opération jusqu'à son terme (le worker la traite en arrière-plan). */
  watch(operation: PluginOperation): Observable<PluginOperation> {
    return interval(1500).pipe(
      startWith(0),
      switchMap(() => this.http.get<PluginOperation>(`/api/admin/plugin-operations/${encodeURIComponent(operation.id)}`)),
      filter((op) => op.status === 'succeeded' || op.status === 'failed'),
      take(1),
      timeout(15 * 60 * 1000),
    );
  }
}
