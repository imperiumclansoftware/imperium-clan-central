import { I18n, TranslatePipe, i18nKey } from 'icc-sdk';
import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import {
  UiAlert, UiBadge, UiButton, UiCell, UiDialog, UiDialogFooter, UiTab, UiTable, UiTableColumn, UiTableEmpty, UiTabs,
  UiTextField,
} from 'ic-angular-uikit';
import { Subject, debounceTime, distinctUntilChanged, switchMap } from 'rxjs';
import {
  CatalogItem, InstalledPlugin, MarketplaceSettings, PLUGIN_KIND_LABELS, PluginAdminService, PluginDependency, PluginKind, PluginOperation, PluginOperationType,
} from '../../core/plugin-admin.service';
import { apiError } from '../../core/admin-api.service';
import { sessionLoader } from '../../core/session';
import { PluginSettingsDialog } from './plugin-settings-dialog';
import { MarketChoice, MarketplacePicker } from '../marketplace/marketplace-picker';

interface Notice {
  readonly tone: 'success' | 'danger' | 'info' | 'warning';
  readonly text: string;
}

/** Libellés et messages sources (traduits à l'affichage) : phrases entières, l'ordre des mots varie selon la langue. */
const OPERATION_LABELS: Record<PluginOperationType, string> = {
  install: i18nKey('Installation'),
  update: i18nKey('Mise à jour'),
  enable: i18nKey('Activation'),
  disable: i18nKey('Désactivation'),
  uninstall: i18nKey('Désinstallation'),
};

const OPERATION_MESSAGES: Record<PluginOperationType, { readonly running: string; readonly done: string; readonly failed: string }> = {
  install: { running: i18nKey('Installation de {plugin} en cours…'), done: i18nKey('Installation de {plugin} terminée.'), failed: i18nKey('Installation de {plugin} en échec : {error}') },
  update: { running: i18nKey('Mise à jour de {plugin} en cours…'), done: i18nKey('Mise à jour de {plugin} terminée.'), failed: i18nKey('Mise à jour de {plugin} en échec : {error}') },
  enable: { running: i18nKey('Activation de {plugin} en cours…'), done: i18nKey('Activation de {plugin} terminée.'), failed: i18nKey('Activation de {plugin} en échec : {error}') },
  disable: { running: i18nKey('Désactivation de {plugin} en cours…'), done: i18nKey('Désactivation de {plugin} terminée.'), failed: i18nKey('Désactivation de {plugin} en échec : {error}') },
  uninstall: { running: i18nKey('Désinstallation de {plugin} en cours…'), done: i18nKey('Désinstallation de {plugin} terminée.'), failed: i18nKey('Désinstallation de {plugin} en échec : {error}') },
};

const STATUS_LABELS: Record<PluginOperation['status'], string> = {
  pending: i18nKey('En attente'),
  running: i18nKey('En cours'),
  succeeded: i18nKey('Réussie'),
  failed: i18nKey('Échec'),
};

@Component({
  selector: 'app-plugins-admin',
  imports: [TranslatePipe, PluginSettingsDialog, MarketplacePicker,
    FormsModule, UiTabs, UiTab, UiTable, UiCell, UiTableEmpty, UiButton, UiBadge, UiAlert, UiTextField, UiDialog,
    UiDialogFooter,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    @for (plugin of withdrawn(); track plugin.id) {
      <ui-alert tone="warning" [title]="withdrawalTitle(plugin)">
        {{ 'Motif indiqué par le market : {reason}' | t: { reason: plugin.withdrawn?.reason || ('non précisé' | t) } }}
        {{ 'Le plugin reste installé et actif : vérifiez s’il faut le désactiver ou le mettre à jour.' | t }}
      </ui-alert>
    }

    <ui-tabs [ariaLabel]="'Gestion des plugins' | t" [(selectedIndex)]="tab">
      <ui-tab [label]="'Market' | t" icon="lucide:store">
        <div class="market-bar">
          @if (market(); as m) {
            <span>
              @if (m.url) {
                {{ 'Market : {url}' | t: { url: m.url } }}
              } @else {
                <strong>{{ 'Aucun market configuré.' | t }}</strong>
              }
              @if (m.locked) {
                <small class="muted">{{ '(imposé par la configuration du serveur)' | t }}</small>
              }
            </span>
          }
          <button uiButton variant="outline" size="sm" icon="lucide:settings" (click)="editMarket.set(true)">{{ 'Configurer le market' | t }}</button>
        </div>
        <div class="toolbar">
          <ui-text-field [label]="'Rechercher' | t" type="search" prefixIcon="lucide:search" [ngModel]="query()"
                         (ngModelChange)="search($event)" clearable />
        </div>
        @if (catalogError()) {
          <ui-alert tone="danger" [title]="'Market indisponible' | t">{{ catalogError() }}</ui-alert>
        }
        <ui-table [data]="catalog()" [columns]="catalogColumns" [caption]="'Plugins disponibles sur le market' | t">
          <ng-template uiCell="name" [uiCellOf]="catalog()" let-item>
            <strong>{{ item.name }}</strong>
            <small class="muted block">{{ item.vendor }} · {{ item.id }}</small>
            @if (requirements(item); as deps) {
              <small class="muted block">{{ 'Requiert {plugins}' | t: { plugins: deps } }}</small>
            }
          </ng-template>
          <ng-template uiCell="type" let-value="value"><ui-badge [tone]="kindTone(value)" pill>{{ kindLabel(value) | t }}</ui-badge></ng-template>
          <ng-template uiCell="installedVersion" [uiCellOf]="catalog()" let-item>
            @if (item.installedVersion) {
              <ui-badge [tone]="item.installedVersion === item.latestVersion ? 'success' : 'warning'" pill>
                {{ item.installedVersion }}
              </ui-badge>
            } @else {
              <span class="muted">—</span>
            }
          </ng-template>
          <ng-template uiCell="actions" [uiCellOf]="catalog()" let-item>
            @if (!item.installedVersion) {
              <button uiButton size="sm" icon="lucide:download" [loading]="busy(item.id)" [disabled]="busy(item.id)"
                      (click)="run('install', item.id, item.latestVersion)">{{ 'Installer' | t }}</button>
            } @else if (item.installedVersion !== item.latestVersion) {
              <button uiButton size="sm" variant="outline" icon="lucide:refresh-cw" [loading]="busy(item.id)"
                      [disabled]="busy(item.id)" (click)="run('update', item.id, item.latestVersion)">
                {{ 'Mettre à jour' | t }}
              </button>
            }
          </ng-template>
          <ng-template uiTableEmpty><p>{{ 'Aucun plugin ne correspond à la recherche.' | t }}</p></ng-template>
        </ui-table>
      </ui-tab>

      <ui-tab [label]="'Installés' | t" icon="lucide:blocks">
        <ui-table [data]="installed()" [columns]="installedColumns" [caption]="'Plugins installés sur cette instance' | t">
          <ng-template uiCell="name" [uiCellOf]="installed()" let-plugin>
            <strong>{{ plugin.name }}</strong>
            @if (plugin.hasSettings && !plugin.settingsComplete) {
              <ui-badge tone="warning" pill>{{ 'À configurer' | t }}</ui-badge>
            }
            @if (plugin.withdrawn) {
              <ui-badge tone="danger" pill [attr.title]="plugin.withdrawn.reason">{{ 'Retiré du market' | t }}</ui-badge>
            }
            <small class="muted block">{{ plugin.vendor }} · {{ plugin.id }}</small>
            @if (plugin.dependencies.length > 0 || plugin.dependents.length > 0) {
              <span class="deps">
                @for (dep of plugin.dependencies; track dep.id) {
                  @if (dep.optional) {
                    <ui-badge [tone]="!dep.satisfied ? 'danger' : dep.active ? 'success' : 'neutral'" appearance="outline" pill
                              [attr.title]="optionalDependencyHint(dep) | t: { name: dep.name, constraint: dep.constraint, version: dep.installedVersion ?? '' }">
                      {{ 'Fonctionne avec {name}' | t: { name: dep.name } }}
                    </ui-badge>
                  } @else {
                    <ui-badge [tone]="dep.satisfied ? 'neutral' : 'danger'" appearance="outline" pill
                              [attr.title]="dep.satisfied ? null : dependencyProblem(dep)">
                      {{ 'Requiert {name} {constraint}' | t: { name: dep.name, constraint: dep.constraint } }}
                    </ui-badge>
                  }
                }
                @if (plugin.dependents.length > 0) {
                  <ui-badge tone="primary" appearance="outline" pill>{{ 'Requis par {names}' | t: { names: namesOf(plugin.dependents) } }}</ui-badge>
                }
              </span>
            }
          </ng-template>
          <ng-template uiCell="type" let-value="value"><ui-badge [tone]="kindTone(value)" pill>{{ kindLabel(value) | t }}</ui-badge></ng-template>
          <ng-template uiCell="enabled" let-value="value">
            <ui-badge [tone]="value ? 'success' : 'neutral'" dot pill>{{ (value ? 'Activé' : 'Désactivé') | t }}</ui-badge>
          </ng-template>
          <ng-template uiCell="actions" [uiCellOf]="installed()" let-plugin>
            <div class="actions">
              @if (plugin.enabled) {
                <button uiButton size="sm" variant="outline" icon="lucide:power-off" [disabled]="busy(plugin.id)"
                        (click)="run('disable', plugin.id)">{{ 'Désactiver' | t }}</button>
              } @else {
                <button uiButton size="sm" variant="outline" icon="lucide:power" [disabled]="busy(plugin.id)"
                        (click)="run('enable', plugin.id)">{{ 'Activer' | t }}</button>
              }
              @if (plugin.hasSettings) {
                <button uiButton size="sm" variant="outline" icon="lucide:sliders-horizontal" (click)="settingsOf.set(plugin)"
                        [attr.aria-label]="'Réglages de {name}' | t: { name: plugin.name }">{{ 'Réglages' | t }}</button>
              }
              <button uiButton size="sm" variant="danger" icon="lucide:trash-2" [disabled]="busy(plugin.id)"
                      (click)="toUninstall.set(plugin)">{{ 'Désinstaller' | t }}</button>
            </div>
          </ng-template>
          <ng-template uiTableEmpty><p>{{ 'Aucun plugin installé. Parcourez le market pour en ajouter.' | t }}</p></ng-template>
        </ui-table>
      </ui-tab>

      <ui-tab [label]="'Historique' | t" icon="lucide:refresh-cw">
        <ui-table [data]="operations()" [columns]="operationColumns" [caption]="'Dernières opérations' | t">
          <ng-template uiCell="type" [uiCellOf]="operations()" let-op>{{ label(op.type) }}</ng-template>
          <ng-template uiCell="status" [uiCellOf]="operations()" let-op>
            <ui-badge [tone]="tone(op)" pill>{{ statusLabel(op) | t }}</ui-badge>
            @if (op.error) {
              <small class="error block">{{ op.error }}</small>
            }
          </ng-template>
          <ng-template uiTableEmpty><p>{{ 'Aucune opération.' | t }}</p></ng-template>
        </ui-table>
      </ui-tab>
    </ui-tabs>

    <app-plugin-settings-dialog [plugin]="settingsOf()" (closed)="settingsOf.set(null)" (saved)="settingsSaved($event)" />

    <ui-dialog [title]="'Market' | t" [open]="editMarket()" (closed)="closeMarket()">
      @if (editMarket()) {
        <app-marketplace-picker [locked]="market()?.locked ?? false" [url]="market()?.url ?? ''" [tester]="marketTester"
                                (choice)="marketChoice.set($event)" />
      }
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="closeMarket()">{{ 'Annuler' | t }}</button>
        <button uiButton [disabled]="marketChoice() === null || savingMarket()" [loading]="savingMarket()" (click)="saveMarket()">{{ 'Enregistrer' | t }}</button>
      </footer>
    </ui-dialog>

    <ui-dialog [title]="'Désinstaller le plugin ?' | t" size="sm" [open]="toUninstall() !== null" (closed)="toUninstall.set(null)">
      <p>{{ 'Le code et les réglages de « {name} » seront supprimés de l’instance. Ses données en base sont conservées et retrouvées en cas de réinstallation.' | t: { name: toUninstall()?.name ?? '' } }}</p>
      @if (toUninstall()?.dependents?.length) {
        <ui-alert tone="warning">{{ 'Impossible tant que ces plugins le requièrent : {names}. Désinstallez-les d’abord.' | t: { names: namesOf(toUninstall()?.dependents ?? []) } }}</ui-alert>
      }
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="toUninstall.set(null)">{{ 'Annuler' | t }}</button>
        <button uiButton variant="danger" [disabled]="!!toUninstall()?.dependents?.length" (click)="confirmUninstall()">{{ 'Désinstaller' | t }}</button>
      </footer>
    </ui-dialog>
  `,
  styles: `
    .market-bar { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; margin-block-start: 1rem; }
    .toolbar { display: flex; gap: 1rem; align-items: end; margin-block: 1rem; max-width: 28rem; }
    .actions { display: flex; flex-wrap: wrap; gap: 0.5rem; }
    .muted { color: var(--ui-color-text-muted); }
    .error { color: var(--ui-color-danger-text, var(--ui-color-danger)); }
    .block { display: block; }
    .deps { display: flex; flex-wrap: wrap; gap: .25rem; margin-block-start: .25rem; }
  `,
})
export class PluginsAdmin {
  private readonly i18n = inject(I18n);
  private readonly api = inject(PluginAdminService);
  private readonly session = sessionLoader();
  private readonly destroyRef = inject(DestroyRef);
  private readonly queries = new Subject<string>();
  private readonly pending = signal<ReadonlySet<string>>(new Set());

  protected readonly tab = signal(0);
  protected readonly query = signal('');
  protected readonly catalog = signal<CatalogItem[]>([]);
  protected readonly catalogError = signal<string | null>(null);
  protected readonly installed = signal<InstalledPlugin[]>([]);
  /** Titre de l'avertissement : tout le plugin ou seulement la version installée. */
  protected withdrawalTitle(plugin: InstalledPlugin): string {
    return plugin.withdrawn?.scope === 'plugin'
      ? this.i18n.t('Plugin retiré du market : {name}', { name: plugin.name })
      : this.i18n.t('Version retirée du market : {name} {version}', { name: plugin.name, version: plugin.version });
  }

  /** Plugins installés que le market a retirés (signalement seulement). */
  protected readonly withdrawn = computed(() => this.installed().filter((p) => p.withdrawn !== null));
  protected readonly operations = signal<PluginOperation[]>([]);
  protected readonly notice = signal<Notice | null>(null);
  protected readonly toUninstall = signal<InstalledPlugin | null>(null);
  protected readonly settingsOf = signal<InstalledPlugin | null>(null);
  protected readonly market = signal<MarketplaceSettings | null>(null);
  protected readonly editMarket = signal(false);
  protected readonly marketChoice = signal<MarketChoice | null>(null);
  protected readonly savingMarket = signal(false);
  protected readonly marketTester = (url: string) => this.api.testMarketplace(url);

  protected closeMarket(): void {
    this.editMarket.set(false);
    this.marketChoice.set(null);
  }

  protected saveMarket(): void {
    const choice = this.marketChoice();
    if (choice === null) return;
    this.savingMarket.set(true);
    this.api.saveMarketplace(choice).subscribe({
      next: (settings) => {
        this.market.set(settings);
        this.savingMarket.set(false);
        this.closeMarket();
        this.notice.set({ tone: 'success', text: this.i18n.t('Market enregistré.') });
        this.loadCatalog(this.query());
      },
      error: (e: unknown) => {
        this.savingMarket.set(false);
        this.closeMarket();
        this.notice.set({ tone: 'danger', text: apiError(e, this.i18n) });
      },
    });
  }

  protected readonly catalogColumns: UiTableColumn<CatalogItem>[] = [
    { key: 'name', header: this.i18n.t('Plugin'), sortable: true },
    { key: 'type', header: this.i18n.t('Type') },
    { key: 'summary', header: this.i18n.t('Description') },
    { key: 'latestVersion', header: this.i18n.t('Dernière version') },
    { key: 'installedVersion', header: this.i18n.t('Installée') },
    { key: 'actions', header: this.i18n.t('Actions'), align: 'end' },
  ];
  protected readonly installedColumns: UiTableColumn<InstalledPlugin>[] = [
    { key: 'name', header: this.i18n.t('Plugin'), sortable: true },
    { key: 'type', header: this.i18n.t('Type') },
    { key: 'version', header: this.i18n.t('Version') },
    { key: 'enabled', header: this.i18n.t('État') },
    { key: 'actions', header: this.i18n.t('Actions'), align: 'end' },
  ];
  protected readonly operationColumns: UiTableColumn<PluginOperation>[] = [
    { key: 'createdAt', header: this.i18n.t('Date'), value: (op) => this.i18n.date(op.createdAt, 'short') },
    { key: 'type', header: this.i18n.t('Opération') },
    { key: 'pluginId', header: this.i18n.t('Plugin') },
    { key: 'resultVersion', header: this.i18n.t('Version'), value: (op) => op.resultVersion ?? op.targetVersion ?? '' },
    { key: 'status', header: this.i18n.t('Résultat') },
    { key: 'requestedBy', header: this.i18n.t('Par') },
  ];

  constructor() {
    this.queries
      .pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed(this.destroyRef))
      .subscribe((q) => this.loadCatalog(q));
    this.refresh();
    this.api.marketplaceSettings().subscribe({ next: (settings) => this.market.set(settings), error: () => this.market.set(null) });
  }

  protected search(query: string): void {
    this.query.set(query);
    this.queries.next(query);
  }

  /** « TMDB ^1.2, Journaux ^1.0 » : nom du plugin requis s'il est connu (installé ou dans la page du catalogue). */
  protected requirements(item: CatalogItem): string | null {
    const entries = Object.entries(item.dependencies ?? {});
    if (entries.length === 0) return null;
    const names = new Map<string, string>([...this.catalog().map((c) => [c.id, c.name] as const), ...this.installed().map((p) => [p.id, p.name] as const)]);
    return entries.map(([id, constraint]) => `${names.get(id) ?? id} ${constraint}`).join(', ');
  }

  /** Info-bulle d'une dépendance facultative (texte source, traduit par le gabarit). */
  protected optionalDependencyHint(dep: PluginDependency): string {
    if (!dep.satisfied) {
      return i18nKey('Facultatif : {name} {version} est activé mais ce plugin attend {constraint}.');
    }
    return dep.active
      ? i18nKey('Facultatif : {name} est activé, ses fonctions sont disponibles.')
      : i18nKey('Facultatif : installez et activez {name} {constraint} pour ajouter ses fonctions.');
  }

  protected dependencyProblem(dep: PluginDependency): string {
    return dep.installedVersion === null
      ? this.i18n.t('Plugin requis non installé.')
      : this.i18n.t('Version {version} installée, désactivée ou incompatible.', { version: dep.installedVersion });
  }

  protected namesOf(plugins: readonly { readonly name: string }[]): string {
    return plugins.map((p) => p.name).join(', ');
  }

  protected busy(pluginId: string): boolean {
    return this.pending().has(pluginId);
  }

  protected kindLabel(kind: unknown): string {
    return PLUGIN_KIND_LABELS[kind as PluginKind] ?? String(kind);
  }

  protected kindTone(kind: unknown): 'primary' | 'warning' | 'neutral' {
    return kind === 'admin' ? 'warning' : kind === 'service' ? 'neutral' : 'primary';
  }

  protected label(type: PluginOperationType): string {
    return this.i18n.t(OPERATION_LABELS[type]);
  }

  protected statusLabel(op: PluginOperation): string {
    return STATUS_LABELS[op.status];
  }

  protected settingsSaved(complete: boolean): void {
    const plugin = this.settingsOf();
    this.settingsOf.set(null);
    this.api.installed().subscribe((list) => this.installed.set(list));
    this.notice.set(complete
      ? { tone: 'success', text: this.i18n.t('Réglages de {name} enregistrés.', { name: plugin?.name ?? '' }) }
      : { tone: 'warning', text: this.i18n.t('Réglages de {name} enregistrés, mais des réglages obligatoires restent à renseigner.', { name: plugin?.name ?? '' }) });
  }

  protected tone(op: PluginOperation): 'success' | 'danger' | 'neutral' {
    return op.status === 'succeeded' ? 'success' : op.status === 'failed' ? 'danger' : 'neutral';
  }

  protected confirmUninstall(): void {
    const plugin = this.toUninstall();
    this.toUninstall.set(null);
    if (plugin) {
      this.run('uninstall', plugin.id);
    }
  }

  protected run(type: PluginOperationType, pluginId: string, version?: string): void {
    this.setPending(pluginId, true);
    this.notice.set({ tone: 'info', text: this.i18n.t(OPERATION_MESSAGES[type].running, { plugin: pluginId }) });

    this.api
      .request(type, pluginId, version)
      .pipe(
        switchMap((op) => this.api.watch(op)),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe({
        next: async (op) => {
          this.setPending(pluginId, false);
          this.notice.set(
            op.status === 'succeeded'
              ? { tone: 'success', text: this.i18n.t(OPERATION_MESSAGES[type].done, { plugin: pluginId }) }
              : { tone: 'danger', text: this.i18n.t(OPERATION_MESSAGES[type].failed, { plugin: pluginId, error: op.error ?? this.i18n.t('erreur inconnue') }) },
          );
          this.refresh();
          await this.session.load(); // routes des plugins actifs et menus (entrées ajoutées ou retirées)
        },
        error: (e: unknown) => {
          this.setPending(pluginId, false);
          this.notice.set({ tone: 'danger', text: errorMessage(e, this.i18n) });
          this.refresh();
        },
      });
  }

  private refresh(): void {
    this.loadCatalog(this.query());
    this.api.installed().subscribe((list) => this.installed.set(list));
    this.api.operations().subscribe((list) => this.operations.set(list));
  }

  private loadCatalog(query: string): void {
    this.api.catalog(query).subscribe({
      next: (page) => {
        this.catalog.set([...page.items]);
        this.catalogError.set(null);
      },
      error: (e: unknown) => this.catalogError.set(errorMessage(e, this.i18n)),
    });
  }

  private setPending(pluginId: string, value: boolean): void {
    const next = new Set(this.pending());
    if (value) {
      next.add(pluginId);
    } else {
      next.delete(pluginId);
    }
    this.pending.set(next);
  }
}

function errorMessage(error: unknown, i18n: I18n): string {
  if (error instanceof HttpErrorResponse) {
    const body: unknown = error.error;
    if (body && typeof body === 'object' && 'error' in body && typeof body.error === 'string') {
      return body.error;
    }
    return i18n.t('Erreur {status}.', { status: error.status });
  }
  return i18n.t('Erreur inattendue.');
}
