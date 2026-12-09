import { i18nKey } from 'icc-sdk';
import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

export interface DocPluginSummary {
  readonly id: string;
  readonly name: string;
  readonly version: string;
  readonly type: 'feature' | 'service' | 'admin';
  readonly enabled: boolean;
  readonly description: string;
  readonly pages: number;
}

export interface DocPage {
  readonly slug: string;
  readonly title: string;
}

export interface DocPluginSheet {
  readonly id: string;
  readonly name: string;
  readonly version: string;
  readonly type: 'feature' | 'service' | 'admin';
  readonly vendor: string;
  readonly description: string;
  readonly core: string;
  readonly enabled: boolean;
  readonly backend: { readonly namespace: string; readonly bundle: string; readonly apiPrefix: string } | null;
  readonly frontend: {
    readonly remote: string;
    readonly exposedModule: string | null;
    readonly widgetsModule: string | null;
    readonly widgets: readonly { readonly code: string; readonly type: string; readonly title: string; readonly permission: string | null }[];
    readonly pages: readonly { readonly label: string; readonly route: string; readonly permission: string | null }[];
  } | null;
  readonly permissions: readonly { readonly code: string; readonly label: string; readonly description: string }[];
  readonly roles: readonly { readonly code: string; readonly name: string; readonly description: string; readonly permissions: readonly string[] }[];
  readonly routes: readonly { readonly name: string; readonly methods: readonly string[]; readonly path: string; readonly permissions: readonly string[] }[];
  readonly pages: readonly DocPage[];
}

/** Documentation technique des plugins installés (droit core.docs.view, vérifié par l'API). */
@Injectable({ providedIn: 'root' })
export class DocsApiService {
  private readonly http = inject(HttpClient);

  plugins(): Observable<DocPluginSummary[]> {
    return this.http.get<DocPluginSummary[]>('/api/admin/docs');
  }

  plugin(id: string): Observable<DocPluginSheet> {
    return this.http.get<DocPluginSheet>(`/api/admin/docs/${encodeURIComponent(id)}`);
  }

  page(id: string, slug: string): Observable<{ slug: string; title: string; html: string }> {
    return this.http.get<{ slug: string; title: string; html: string }>(`/api/admin/docs/${encodeURIComponent(id)}/pages/${encodeURIComponent(slug)}`);
  }
}

/** Libellés sources (traduits à l'affichage avec `| t`). */
export const PLUGIN_TYPE_LABELS: Record<DocPluginSummary['type'], string> = {
  feature: i18nKey('Fonctionnalité'),
  service: i18nKey('Service'),
  admin: i18nKey('Administration'),
};
