import { HttpClient } from '@angular/common/http';
import { DOCUMENT, Injectable, Type, inject } from '@angular/core';
import { UiDashboardItem, UiDashboardLayout, UiWidgetCategory, UiWidgetDefinition } from 'ic-angular-uikit';
import { I18n, i18nKey } from 'icc-sdk';
import { Observable } from 'rxjs';
import { ModulesWidget } from '../features/home/widgets/modules-widget';
import { UnavailableWidget } from '../features/home/widgets/unavailable-widget';
import { WelcomeWidget } from '../features/home/widgets/welcome-widget';
import { AuthService } from './auth.service';
import { ActivePlugin, PluginService, loadPluginWidgets } from './plugin.service';
import { appIcon } from './icons';

export interface DashboardState {
  /** Disposition du membre (null : jamais personnalisée ou réinitialisée). */
  readonly layout: UiDashboardLayout | null;
  /** Disposition par défaut du site (null : celle du code). */
  readonly default: UiDashboardLayout | null;
}

/** Catégorie des widgets du cœur dans le catalogue. */
const CORE_CATEGORY = 'Imperium Clan Central';

/** Disposition d'origine (code) : utilisée tant que l'administrateur n'en a pas défini une autre. */
export const ORIGINAL_LAYOUT: UiDashboardItem[] = [
  { id: 'bienvenue', type: 'core--welcome', x: 0, y: 0, w: 12, h: 2 },
  { id: 'modules', type: 'core--modules', x: 0, y: 2, w: 12, h: 2 },
];

/**
 * Tableau de bord de l'accueil : catalogue des widgets (cœur + plugins actifs, filtrés par droits) et
 * enregistrement des dispositions (membre, défaut du site).
 * Type d'un widget de plugin : « {id du plugin, points → _}--{code} » (caractères admis par l'uikit).
 */
@Injectable({ providedIn: 'root' })
export class DashboardService {
  private readonly http = inject(HttpClient);
  private readonly plugins = inject(PluginService);
  private readonly auth = inject(AuthService);
  private readonly i18n = inject(I18n);
  private readonly document = inject(DOCUMENT);

  /** Définitions de widgets disponibles pour le membre (charge le code des widgets des plugins). */
  async widgets(): Promise<{ widgets: UiWidgetDefinition<object>[]; categories: UiWidgetCategory[] }> {
    const core: UiWidgetDefinition<object>[] = [
      {
        type: 'core--welcome', title: this.i18n.t(i18nKey('Bienvenue')), description: this.i18n.t(i18nKey('Nom du site, salutation et date du jour.')),
        icon: 'fa:house', category: CORE_CATEGORY, component: WelcomeWidget, defaultSize: { w: 12, h: 2 }, minW: 3, minH: 2, maxInstances: 1,
      },
      {
        type: 'core--modules', title: this.i18n.t(i18nKey('Modules')), description: this.i18n.t(i18nKey('Raccourcis vers les pages des plugins.')),
        icon: 'fa:cubes', category: CORE_CATEGORY, component: ModulesWidget, defaultSize: { w: 12, h: 2 }, minW: 3, minH: 2, maxInstances: 1,
      },
    ];
    const categories: UiWidgetCategory[] = [{ name: CORE_CATEGORY, icon: 'fa:house' }];
    const withWidgets = this.plugins.plugins().filter((p) => p.widgetsModule && p.widgets.some((w) => !w.permission || this.auth.can(w.permission)));
    const loaded = await Promise.all(withWidgets.map(async (plugin) => ({ plugin, components: await this.load(plugin) })));
    const fromPlugins = loaded.flatMap(({ plugin, components }) => {
      categories.push({ name: plugin.name, icon: 'fa:puzzle-piece' });
      return plugin.widgets
        .filter((w) => !w.permission || this.auth.can(w.permission))
        .map((w): UiWidgetDefinition<object> => ({
          type: DashboardService.type(plugin.id, w.code),
          title: w.title,
          description: w.description,
          icon: appIcon(w.icon),
          category: plugin.name,
          component: (components[w.code] as Type<unknown> | undefined) ?? UnavailableWidget,
          defaultSize: w.defaultSize,
          minW: w.minW, minH: w.minH, maxW: w.maxW, maxH: w.maxH, maxInstances: w.maxInstances,
        }));
    });
    return { widgets: [...core, ...fromPlugins], categories };
  }

  state(): Observable<DashboardState> {
    return this.http.get<DashboardState>('/api/me/dashboard');
  }

  save(layout: UiDashboardLayout): Observable<unknown> {
    return this.http.put('/api/me/dashboard', { layout });
  }

  reset(): Observable<DashboardState> {
    return this.http.delete<DashboardState>('/api/me/dashboard');
  }

  saveDefault(layout: UiDashboardLayout): Observable<unknown> {
    return this.http.put('/api/admin/dashboard', { layout });
  }

  resetDefault(): Observable<unknown> {
    return this.http.delete('/api/admin/dashboard');
  }

  static type(pluginId: string, code: string): string {
    return `${pluginId.replace(/\./g, '_')}--${code}`;
  }

  private async load(plugin: ActivePlugin): Promise<Readonly<Record<string, unknown>>> {
    try {
      return await loadPluginWidgets(plugin, this.document);
    } catch (error: unknown) {
      console.error(`[dashboard] Widgets de ${plugin.id} indisponibles`, error);
      return {};
    }
  }
}
