import { HttpClient } from '@angular/common/http';
import { DOCUMENT, Injectable, computed, inject, signal } from '@angular/core';
import { Route, Router, Routes } from '@angular/router';
import { catchError, firstValueFrom, of } from 'rxjs';
import { baseRoutes, withExtraRoutes } from '../app.routes';
import { authGuard } from './auth.guard';
import { permissionGuard } from './permission.guard';
import { withAppBase } from './app-base';
import { federationReady } from './federation';

/** Plugin actif tel que décrit par GET /api/plugins. */
export interface ActivePlugin {
  readonly id: string;
  readonly name: string;
  readonly version: string;
  /** URL same-origin du remoteEntry.json (servi par l'API, utilisateurs connectés uniquement). */
  readonly remoteEntry: string;
  /** Module des pages (null : plugin sans pages, widgets seulement). */
  readonly exposedModule: string | null;
  /** feature : pages /p/{id} et menus du site ; admin : pages /admin/p/{id} dans l'Administration */
  readonly type: 'feature' | 'service' | 'admin';
  readonly menu: readonly PluginPage[];
  /** Module exposé des widgets de tableau de bord (null : aucun). */
  readonly widgetsModule: string | null;
  readonly widgets: readonly PluginWidget[];
}

/** Widget de tableau de bord déclaré par un plugin (frontend.widgets ; titre et description traduits). */
export interface PluginWidget {
  readonly code: string;
  readonly title: string;
  readonly description?: string;
  readonly icon?: string;
  /** Code complet du droit requis pour l'ajouter et le voir. */
  readonly permission?: string;
  readonly defaultSize: { readonly w: number; readonly h: number };
  readonly minW?: number;
  readonly minH?: number;
  readonly maxW?: number;
  readonly maxH?: number;
  readonly maxInstances?: number;
}

/** Page déclarée par un plugin (frontend.menu de plugin.json). */
export interface PluginPage {
  readonly label: string;
  readonly path: string;
  readonly icon: string | null;
  /** Code complet du droit requis (obligatoire pour une page d'administration). */
  readonly permission: string | null;
}

/** Lien vers une page d'un plugin d'administration : /admin/p/{id}/{path}. */
export function adminPluginLink(pluginId: string, path = ''): string[] {
  return ['/admin/p', pluginId, ...path.split('/').filter((s) => s !== '')];
}

/** Lien vers une page d'un plugin : /p/{id}/{path}, sans segment vide (qui ne correspondrait à aucune route). */
export function pluginLink(pluginId: string, path = ''): string[] {
  return ['/p', pluginId, ...path.split('/').filter((s) => s !== '')];
}

/** Module exposé par un plugin : ses routes, montées sous /p/{id}. */
interface PluginModule {
  readonly routes?: Routes;
  readonly default?: Routes;
}

/**
 * Découvre les plugins actifs et ajoute une route /p/{id} par plugin.
 * Le code d'un plugin n'est téléchargé qu'à la première visite de sa route (loadChildren).
 * Un plugin installé est du code de confiance (paquet signé) : il s'exécute avec les droits de l'application.
 */
@Injectable({ providedIn: 'root' })
export class PluginService {
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);
  private readonly document = inject(DOCUMENT);
  private readonly list = signal<readonly ActivePlugin[]>([]);

  readonly plugins = this.list.asReadonly();
  readonly adminPlugins = computed(() => this.list().filter((p) => p.type === 'admin'));
  /** Droits qui ouvrent l'accès à l'Administration via une page de plugin. */
  readonly adminPermissions = computed(() =>
    this.adminPlugins().flatMap((p) => p.menu.map((m) => m.permission).filter((c): c is string => c !== null)),
  );

  async load(): Promise<void> {
    const plugins = await firstValueFrom(this.http.get<ActivePlugin[]>('/api/plugins').pipe(catchError(() => of([]))));
    this.list.set(plugins);
    // Un plugin de service n'a pas de pages (au plus des widgets) : pas de route /p/{id}.
    const features = plugins.filter((p) => p.type === 'feature').map((p) => this.route(p));
    const admin = plugins.filter((p) => p.type === 'admin').map((p) => this.adminRoute(p));
    // Les pages des plugins d'administration sont des enfants de /admin : elles s'affichent dans sa mise en page.
    this.router.resetConfig(
      withExtraRoutes(baseRoutes, features).map((r) => (r.path === 'admin' ? { ...r, children: [...(r.children ?? []), ...admin] } : r)),
    );
  }

  clear(): void {
    this.list.set([]);
    this.router.resetConfig(baseRoutes);
  }

  private adminRoute(plugin: ActivePlugin): Route {
    const permissions = plugin.menu.map((m) => m.permission).filter((c): c is string => c !== null);
    return {
      path: `p/${plugin.id}`,
      title: plugin.name,
      canActivate: [permissionGuard(...permissions)],
      loadChildren: () => loadPluginRoutes({ ...plugin, remoteEntry: withAppBase(plugin.remoteEntry, this.document) }),
    };
  }

  private route(plugin: ActivePlugin): Route {
    return {
      path: `p/${plugin.id}`,
      title: plugin.name,
      canActivate: [authGuard],
      // remoteEntry est chargé par Native Federation (fetch), hors HttpClient : on y applique le chemin de base.
      loadChildren: () => loadPluginRoutes({ ...plugin, remoteEntry: withAppBase(plugin.remoteEntry, this.document) }),
    };
  }
}

/**
 * Charge le module des widgets d'un plugin (frontend.widgetsModule) : objet `widgets` { code: composant }.
 * Le remote est initialisé une seule fois par Native Federation, même s'il sert aussi des routes.
 */
export async function loadPluginWidgets(plugin: ActivePlugin, document: Document): Promise<Readonly<Record<string, unknown>>> {
  if (!plugin.widgetsModule) {
    return {};
  }
  const federation = await (await federationReady).initRemoteEntry(withAppBase(plugin.remoteEntry, document), plugin.id);
  const module = await federation.loadRemoteModule<{ readonly widgets?: Readonly<Record<string, unknown>> }>(plugin.id, plugin.widgetsModule);
  return module.widgets ?? {};
}

async function loadPluginRoutes(plugin: ActivePlugin): Promise<Routes> {
  try {
    const federation = await (await federationReady).initRemoteEntry(plugin.remoteEntry, plugin.id);
    if (!plugin.exposedModule) {
      throw new Error(`Le plugin ${plugin.id} n'a pas de pages.`);
    }
    const module = await federation.loadRemoteModule<PluginModule>(plugin.id, plugin.exposedModule);
    const routes = module.routes ?? module.default;
    if (!Array.isArray(routes)) {
      throw new Error(`Le module ${plugin.exposedModule} n'exporte pas de routes.`);
    }
    return routes;
  } catch (error: unknown) {
    console.error(`[plugins] Chargement de ${plugin.id} impossible`, error);
    const { PluginError } = await import('../features/plugin-error/plugin-error');
    return [{ path: '**', component: PluginError, data: { plugin: plugin.name } }];
  }
}
