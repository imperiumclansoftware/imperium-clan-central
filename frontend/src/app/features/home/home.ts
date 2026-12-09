import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import {
  UiAlert, UiButton, UiDashboard, UiDashboardConfig, UiDashboardItem, UiDashboardLayout, UiDashboardToolbar, UiLoader, UiWidgetCategory,
  UiWidgetDefinition, sanitizeDashboardLayout,
} from 'ic-angular-uikit';
import { I18n, TranslatePipe } from 'icc-sdk';
import { AuthService } from '../../core/auth.service';
import { DashboardService, ORIGINAL_LAYOUT } from '../../core/dashboard.service';
import { PERMISSIONS } from '../../core/permissions';

type SaveState = 'loading' | 'default' | 'saving' | 'saved' | 'error';

/**
 * Accueil : tableau de bord personnalisable (uikit). Chaque membre arrange ses widgets ; la disposition est
 * enregistrée sur son compte (800 ms après la dernière modification). Sans disposition personnelle : celle par
 * défaut du site (définie par un administrateur), sinon celle d'origine.
 */
@Component({
  selector: 'app-home',
  imports: [TranslatePipe, UiDashboard, UiDashboardToolbar, UiDashboardConfig, UiButton, UiAlert, UiLoader],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (state() === 'error') {
      <ui-alert tone="danger" class="alert">{{ 'La disposition n’a pas pu être enregistrée. Elle sera renvoyée à la prochaine modification.' | t }}</ui-alert>
    }
    @if (notice(); as n) {
      <ui-alert tone="success" class="alert" dismissible (dismissed)="notice.set(null)">{{ n }}</ui-alert>
    }
    @if (widgets(); as defs) {
      <ui-dashboard [ariaLabel]="'Tableau de bord' | t" [widgets]="defs" [widgetCategories]="categories()" [(items)]="items"
                    [customizeLabel]="'Personnaliser' | t" [doneLabel]="'Terminer' | t"
                    [emptyLabel]="'Aucun widget : cliquez sur « Personnaliser » pour en ajouter.' | t"
                    [otherCategoryLabel]="'Autres' | t" (layoutChange)="scheduleSave($event)">
        <p uiDashboardToolbar class="status" role="status">{{ statusText() }}</p>
        <section uiDashboardConfig class="config">
          <button uiButton type="button" variant="outline" size="sm" icon="lucide:rotate-ccw" (click)="reset()">
            {{ 'Rétablir la disposition par défaut' | t }}
          </button>
          @if (canSetDefault()) {
            <p class="muted">{{ 'Administrateur : la disposition par défaut du site est proposée aux nouveaux comptes et à ceux qui la rétablissent.' | t }}</p>
            <button uiButton type="button" variant="outline" size="sm" icon="lucide:save" (click)="saveAsDefault()">
              {{ 'En faire la disposition du site' | t }}
            </button>
            <button uiButton type="button" variant="ghost" size="sm" (click)="resetDefault()">
              {{ 'Site : revenir à l’origine' | t }}
            </button>
          }
        </section>
      </ui-dashboard>
    } @else {
      <ui-loader [label]="'Chargement du tableau de bord' | t" />
    }
  `,
  styles: `
    .alert { display: block; margin-block-end: 1rem; }
    .status { margin: 0; color: var(--ui-color-text-muted); font-size: .875rem; }
    .config { display: grid; gap: .5rem; padding-block-start: 1rem; border-block-start: 1px solid var(--ui-color-border); min-inline-size: 0; }
    .config [uiButton] { inline-size: 100%; max-inline-size: 100%; white-space: normal; block-size: auto; min-block-size: 2rem; justify-content: center; text-align: center; }
    .muted { margin: 0; color: var(--ui-color-text-muted); font-size: .875rem; }
  `,
})
export class Home {
  private readonly dashboard = inject(DashboardService);
  private readonly auth = inject(AuthService);
  private readonly i18n = inject(I18n);

  protected readonly widgets = signal<UiWidgetDefinition<object>[] | null>(null);
  protected readonly categories = signal<UiWidgetCategory[]>([]);
  protected readonly items = signal<UiDashboardItem[]>([]);
  protected readonly state = signal<SaveState>('loading');
  protected readonly notice = signal<string | null>(null);
  protected readonly canSetDefault = computed(() => this.auth.can(PERMISSIONS.settings));
  private siteDefault: unknown = null;
  private timer: ReturnType<typeof setTimeout> | undefined;
  private pending: UiDashboardLayout | null = null;

  constructor() {
    inject(DestroyRef).onDestroy(() => {
      clearTimeout(this.timer);
      if (this.pending) void this.flush(); // ne pas perdre la dernière modification en quittant la page
    });
    void this.load();
  }

  protected statusText(): string {
    return {
      loading: this.i18n.t('Chargement…'),
      default: this.i18n.t('Disposition par défaut'),
      saving: this.i18n.t('Enregistrement…'),
      saved: this.i18n.t('Disposition enregistrée'),
      error: this.i18n.t('Échec de l’enregistrement'),
    }[this.state()];
  }

  protected scheduleSave(layout: UiDashboardLayout): void {
    this.pending = layout;
    clearTimeout(this.timer);
    this.timer = setTimeout(() => void this.flush(), 800);
  }

  protected async reset(): Promise<void> {
    clearTimeout(this.timer);
    this.pending = null;
    const state = await firstValueFrom(this.dashboard.reset());
    this.siteDefault = state.default;
    this.items.set(this.defaultItems());
    this.state.set('default');
  }

  protected async saveAsDefault(): Promise<void> {
    const layout: UiDashboardLayout = { version: 1, columns: 12, items: this.items() };
    await firstValueFrom(this.dashboard.saveDefault(layout));
    this.siteDefault = layout;
    this.notice.set(this.i18n.t('Disposition par défaut du site enregistrée.'));
  }

  protected async resetDefault(): Promise<void> {
    await firstValueFrom(this.dashboard.resetDefault());
    this.siteDefault = null;
    this.notice.set(this.i18n.t('Disposition d’origine rétablie pour le site.'));
  }

  private async load(): Promise<void> {
    const [{ widgets, categories }, state] = await Promise.all([
      this.dashboard.widgets(),
      firstValueFrom(this.dashboard.state()).catch(() => ({ layout: null, default: null })),
    ]);
    this.categories.set(categories);
    this.siteDefault = state.default;
    // Données venues du serveur : toujours revalidées (types connus, tailles bornées, chevauchements résolus).
    const own = state.layout ? sanitizeDashboardLayout(state.layout, { columns: 12, types: widgets }) : [];
    this.items.set(own.length > 0 ? own : this.defaultItems(widgets));
    this.state.set(own.length > 0 ? 'saved' : 'default');
    this.widgets.set(widgets);
  }

  private defaultItems(widgets = this.widgets() ?? []): UiDashboardItem[] {
    const fromSite = this.siteDefault ? sanitizeDashboardLayout(this.siteDefault, { columns: 12, types: widgets }) : [];
    return fromSite.length > 0 ? fromSite : sanitizeDashboardLayout(ORIGINAL_LAYOUT, { columns: 12, types: widgets });
  }

  private async flush(): Promise<void> {
    const layout = this.pending;
    if (!layout) return;
    this.pending = null;
    this.state.set('saving');
    try {
      await firstValueFrom(this.dashboard.save(layout));
      this.state.set(this.pending ? 'saving' : 'saved');
    } catch {
      this.pending ??= layout;
      this.state.set('error');
    }
  }
}
