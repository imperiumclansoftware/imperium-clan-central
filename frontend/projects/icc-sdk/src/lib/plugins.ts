import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { catchError, firstValueFrom, of } from 'rxjs';

/** Plugin chargé par le serveur (GET /api/plugins/loaded), avec ou sans interface. */
export interface IccActivePlugin {
  readonly id: string;
  readonly version: string;
}

/**
 * Plugins actifs de l'instance, pour les dépendances facultatives (cœur ≥ 0.1.8, ADR 0012) : un plugin affiche une
 * fonction seulement si le plugin qui la fournit est actif.
 *
 *   private readonly plugins = inject(IccPlugins);
 *   protected readonly immich = this.plugins.has('imperium.immich');   // Signal<boolean>
 *   await this.plugins.ready();                                         // liste chargée (une fois par page)
 */
@Injectable({ providedIn: 'root' })
export class IccPlugins {
  private readonly http = inject(HttpClient);
  private readonly list = signal<readonly IccActivePlugin[]>([]);
  private loading: Promise<void> | null = null;

  readonly plugins = this.list.asReadonly();

  /** Charge la liste au premier appel (les suivants réutilisent la même promesse). */
  ready(): Promise<void> {
    this.loading ??= firstValueFrom(this.http.get<IccActivePlugin[]>('/api/plugins/loaded').pipe(catchError(() => of([])))).then((plugins) =>
      this.list.set(plugins),
    );
    return this.loading;
  }

  /** Signal vrai quand le plugin est actif ; déclenche le chargement de la liste si besoin. */
  has(pluginId: string) {
    void this.ready();
    return computed(() => this.list().some((p) => p.id === pluginId));
  }
}
