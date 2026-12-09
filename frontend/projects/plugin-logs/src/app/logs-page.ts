import { I18n, TranslatePipe, i18nKey } from 'icc-sdk';
import { HttpClient, HttpParams } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import {
  UiAlert, UiBadge, UiButton, UiCard, UiCell, UiCheckbox, UiDialog, UiDialogFooter, UiSelect, UiSelectOption, UiTab, UiTable,
  UiTableColumn, UiTableEmpty, UiTableRowEvent, UiTabs, UiTextField,
} from 'ic-angular-uikit';
import { Subject, debounceTime } from 'rxjs';

type Level = 'debug' | 'info' | 'notice' | 'warning' | 'error' | 'critical' | 'alert' | 'emergency';

interface LogEntry {
  readonly id: string;
  readonly createdAt: string;
  readonly level: Level;
  readonly channel: string;
  readonly message: string;
  readonly requestMethod: string | null;
  readonly requestPath: string | null;
  readonly user: string | null;
  readonly hasContext: boolean;
  readonly context?: unknown;
}

interface Summary {
  readonly last24h: Record<Level, number>;
  readonly channels: readonly string[];
  readonly total: number;
  readonly oldest: string | null;
}

interface Settings {
  readonly minLevel: Level;
  readonly retentionDays: number;
  readonly excludedChannels: readonly string[];
  readonly quietChannels: readonly string[];
  readonly lastPurgeAt: string | null;
}

/** API du plugin (montée par le cœur sous /api/ext/{id}). */
const API = '/api/ext/imperium.logs';
/** Domaine de traduction du plugin (textes des gabarits : fourni par les routes). */
const DOMAIN = 'imperium.logs';
const PERMISSIONS = { view: 'imperium.logs.view', purge: 'imperium.logs.purge', configure: 'imperium.logs.configure' } as const;

const LEVELS: readonly { readonly value: Level; readonly label: string; readonly tone: 'neutral' | 'primary' | 'success' | 'warning' | 'danger' }[] = [
  { value: 'debug', label: i18nKey('Débogage'), tone: 'neutral' },
  { value: 'info', label: i18nKey('Information'), tone: 'primary' },
  { value: 'notice', label: i18nKey('Remarque'), tone: 'success' },
  { value: 'warning', label: i18nKey('Avertissement'), tone: 'warning' },
  { value: 'error', label: i18nKey('Erreur'), tone: 'danger' },
  { value: 'critical', label: i18nKey('Critique'), tone: 'danger' },
  { value: 'alert', label: i18nKey('Alerte'), tone: 'danger' },
  { value: 'emergency', label: i18nKey('Urgence'), tone: 'danger' },
];

/** Canaux Symfony courants, proposés dans les réglages même s'ils n'ont encore rien journalisé. */
const KNOWN_CHANNELS = ['app', 'request', 'security', 'messenger', 'http_client', 'cache', 'console', 'mailer', 'php', 'deprecation'];


@Component({
  selector: 'logs-page',
  imports: [TranslatePipe, 
    FormsModule, UiTabs, UiTab, UiTable, UiCell, UiTableEmpty, UiBadge, UiButton, UiAlert, UiCard, UiSelect, UiTextField,
    UiCheckbox, UiDialog, UiDialogFooter,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="head">
      <h1>{{ 'Journaux' | t }}</h1>
      <button uiButton variant="outline" icon="lucide:refresh-cw" (click)="refresh()">{{ 'Actualiser' | t }}</button>
    </header>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    @if (summary(); as s) {
      <div class="tiles" role="list" [attr.aria-label]="'Dernières 24 heures' | t">
        <ui-card appearance="outlined" role="listitem"><span class="tile__value danger">{{ errors24h() }}</span><span class="tile__label">{{ 'erreurs (24 h)' | t }}</span></ui-card>
        <ui-card appearance="outlined" role="listitem"><span class="tile__value warning">{{ s.last24h.warning }}</span><span class="tile__label">{{ 'avertissements (24 h)' | t }}</span></ui-card>
        <ui-card appearance="outlined" role="listitem"><span class="tile__value">{{ s.total }}</span><span class="tile__label">{{ 'entrées conservées' | t }}</span></ui-card>
        <ui-card appearance="outlined" role="listitem"><span class="tile__value small">{{ s.oldest ? format(s.oldest) : '—' }}</span><span class="tile__label">{{ 'plus ancienne entrée' | t }}</span></ui-card>
      </div>
    }

    <ui-tabs [ariaLabel]="'Journaux' | t">
      <ui-tab [label]="'Journal' | t" icon="lucide:scroll-text">
        <form class="filters" (ngSubmit)="search()">
          <ui-select [label]="'Niveau minimal' | t" name="level" [options]="levelFilterOptions" [(ngModel)]="level" (selectionChange)="search()" />
          <ui-select [label]="'Canal' | t" name="channel" [options]="channelOptions()" [(ngModel)]="channel" (selectionChange)="search()" />
          <ui-text-field [label]="'Rechercher' | t" name="q" type="search" prefixIcon="lucide:search" clearable [ngModel]="query()"
                         (ngModelChange)="query.set($event); queries.next($event)" [hint]="'Message, utilisateur ou chemin' | t" />
          <ui-text-field [label]="'Depuis' | t" name="from" type="datetime-local" [(ngModel)]="from" (ngModelChange)="search()" />
          <ui-text-field [label]="'Jusqu’à' | t" name="to" type="datetime-local" [(ngModel)]="to" (ngModelChange)="search()" />
        </form>
        <div class="actions">
          @if (can(perms.purge)) {
            <button uiButton variant="danger" size="sm" icon="lucide:trash-2" (click)="purgeOpen.set(true)">{{ 'Purger…' | t }}</button>
          }
        </div>

        <ui-table [data]="entries()" [columns]="columns" [caption]="'Entrées du journal (la plus récente d’abord)' | t" dense clickableRows
                  (rowClick)="open($event)" paginated manualPagination [totalItems]="total()" [(page)]="page"
                  [pageSize]="pageSize" [pageSizeOptions]="[pageSize]" (paginationChange)="load()">
          <ng-template uiCell="createdAt" let-value="value"><span class="nowrap">{{ format($any(value)) }}</span></ng-template>
          <ng-template uiCell="level" let-value="value">
            <ui-badge [tone]="levelTone($any(value))" pill>{{ levelLabel($any(value)) | t }}</ui-badge>
          </ng-template>
          <ng-template uiCell="channel" let-value="value"><code>{{ value }}</code></ng-template>
          <ng-template uiCell="message" [uiCellOf]="entries()" let-e>
            <span class="message">{{ e.message }}</span>
            @if (e.requestPath) { <small class="muted block">{{ e.requestMethod }} {{ e.requestPath }}</small> }
          </ng-template>
          <ng-template uiTableEmpty><p>{{ 'Aucune entrée ne correspond aux filtres.' | t }}</p></ng-template>
        </ui-table>
      </ui-tab>

      @if (can(perms.configure)) {
        <ui-tab [label]="'Réglages' | t" icon="lucide:settings">
          @if (settings(); as st) {
            <form class="settings" (ngSubmit)="saveSettings()">
              <ui-card appearance="outlined">
                <div class="grid">
                  <ui-select [label]="'Niveau minimal enregistré' | t" name="minLevel" [options]="levelOptions" [(ngModel)]="minLevel"
                             [hint]="'Les messages moins graves ne sont pas enregistrés.' | t" />
                  <ui-text-field [label]="'Durée de conservation (jours)' | t" name="retention" type="number" [(ngModel)]="retentionDays"
                                 [hint]="'Entre 1 et 365. Les journaux contiennent des données personnelles (IP, identifiants).' | t" />
                </div>
              </ui-card>
              <ui-card appearance="outlined">
                <fieldset class="channels">
                  <legend>{{ 'Canaux bavards : seulement les avertissements et plus graves' | t }}</legend>
                  @for (c of settingsChannels(); track c) {
                    <ui-checkbox [checked]="quiet().has(c)" [disabled]="excluded().has(c)" (changed)="toggle(quiet, c, $event)"><code>{{ c }}</code></ui-checkbox>
                  }
                </fieldset>
              </ui-card>
              <ui-card appearance="outlined">
                <fieldset class="channels">
                  <legend>{{ 'Canaux jamais enregistrés' | t }}</legend>
                  @for (c of settingsChannels(); track c) {
                    <ui-checkbox [checked]="excluded().has(c)" (changed)="toggle(excluded, c, $event)"><code>{{ c }}</code></ui-checkbox>
                  }
                </fieldset>
              </ui-card>
              <p class="muted">
                {{ 'Dernière purge automatique : {date}. Les entrées plus anciennes que la durée de conservation sont supprimées au plus une fois par heure.' | t: { date: st.lastPurgeAt ? format(st.lastPurgeAt) : ('jamais' | t) } }}
              </p>
              <div><button uiButton type="submit" icon="lucide:save" [loading]="saving()">{{ 'Enregistrer' | t }}</button></div>
            </form>
          }
        </ui-tab>
      }
    </ui-tabs>

    <!-- Détail d'une entrée -->
    <ui-dialog [title]="'Entrée du journal' | t" size="lg" [open]="selected() !== null" (closed)="selected.set(null)">
      @if (selected(); as e) {
        <dl class="detail">
          <dt>{{ 'Date' | t }}</dt><dd>{{ format(e.createdAt) }}</dd>
          <dt>{{ 'Niveau' | t }}</dt><dd><ui-badge [tone]="levelTone(e.level)" pill>{{ levelLabel(e.level) | t }}</ui-badge></dd>
          <dt>{{ 'Canal' | t }}</dt><dd><code>{{ e.channel }}</code></dd>
          <dt>{{ 'Requête' | t }}</dt><dd>{{ e.requestPath ? e.requestMethod + ' ' + e.requestPath : '—' }}</dd>
          <dt>{{ 'Utilisateur' | t }}</dt><dd>{{ e.user ?? '—' }}</dd>
          <dt>{{ 'Message' | t }}</dt><dd class="message-full">{{ e.message }}</dd>
        </dl>
        @if (e.context) {
          <h2 class="context-title">{{ 'Contexte' | t }}</h2>
          <pre class="context" tabindex="0">{{ json(e.context) }}</pre>
        }
      }
      <footer uiDialogFooter><button uiButton variant="ghost" (click)="selected.set(null)">{{ 'Fermer' | t }}</button></footer>
    </ui-dialog>

    <!-- Purge -->
    <ui-dialog [title]="'Purger les journaux' | t" size="sm" [open]="purgeOpen()" (closed)="purgeOpen.set(false)">
      <form id="purge-form" class="purge" (ngSubmit)="purge()">
        <ui-text-field [label]="'Supprimer les entrées de plus de (jours)' | t" name="purgeDays" type="number" [(ngModel)]="purgeDays"
                       [hint]="'0 = supprimer toutes les entrées.' | t" />
      </form>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="purgeOpen.set(false)">{{ 'Annuler' | t }}</button>
        <button uiButton variant="danger" type="submit" form="purge-form" icon="lucide:trash-2">{{ 'Purger' | t }}</button>
      </footer>
    </ui-dialog>
  `,
  styles: `
    .head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
    .tiles { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(12rem, 100%), 1fr)); margin-block: 1rem; }
    .tiles ui-card { display: block; }
    .tile__value { display: block; font-size: 1.75rem; font-weight: var(--ui-font-weight-bold); line-height: 1.2; }
    .tile__label { display: block; }
    .tile__value.small { font-size: 1rem; }
    .tile__value.danger { color: var(--ui-color-danger-text, var(--ui-color-danger)); }
    .tile__value.warning { color: var(--ui-color-warning-text, var(--ui-color-warning)); }
    .tile__label, .muted { color: var(--ui-color-text-muted); }
    .filters { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(13rem, 100%), 1fr)); align-items: end; margin-top: 1rem; }
    .actions { display: flex; justify-content: end; margin-block: 0.75rem; min-height: 0.5rem; }
    .message { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
    .nowrap { white-space: nowrap; }
    .block { display: block; }
    .detail { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 0.4rem 1rem; margin: 0; }
    .detail dt { color: var(--ui-color-text-muted); }
    .detail dd { margin: 0; overflow-wrap: anywhere; }
    .message-full { white-space: pre-wrap; }
    .context-title { font-size: 1rem; margin: 1.25rem 0 0.5rem; }
    .context { max-height: 24rem; overflow: auto; margin: 0; padding: 0.75rem; border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-md); background: var(--ui-color-surface-sunken); font-family: var(--ui-font-family-mono); font-size: 0.8rem; }
    .settings { display: grid; gap: 1rem; max-width: 52rem; margin-top: 1rem; }
    .grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(16rem, 100%), 1fr)); }
    .channels { display: grid; gap: 0.5rem; grid-template-columns: repeat(auto-fill, minmax(10rem, 1fr)); margin: 0; padding: 0; border: 0; }
    .channels legend { margin-bottom: 0.5rem; font-weight: var(--ui-font-weight-medium); }
    .purge { display: grid; gap: 1rem; }
  `,
})
export class LogsPage {
  private readonly http = inject(HttpClient);
  private readonly i18n = inject(I18n);
  private readonly t = this.i18n.scope(DOMAIN);
  protected readonly queries = new Subject<string>();
  protected readonly perms = PERMISSIONS;
  protected readonly pageSize = 50;

  private readonly permissions = signal<ReadonlySet<string>>(new Set());
  protected readonly summary = signal<Summary | null>(null);
  protected readonly entries = signal<LogEntry[]>([]);
  protected readonly total = signal(0);
  protected readonly page = signal(1);
  protected readonly level = signal<Level | ''>('');
  protected readonly channel = signal('');
  protected readonly query = signal('');
  protected readonly from = signal('');
  protected readonly to = signal('');
  protected readonly selected = signal<LogEntry | null>(null);
  protected readonly notice = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);
  protected readonly purgeOpen = signal(false);
  protected readonly purgeDays = signal(30);

  protected readonly settings = signal<Settings | null>(null);
  protected readonly minLevel = signal<Level>('info');
  protected readonly retentionDays = signal(30);
  protected readonly excluded = signal<ReadonlySet<string>>(new Set());
  protected readonly quiet = signal<ReadonlySet<string>>(new Set());
  protected readonly saving = signal(false);

  protected readonly levelOptions: UiSelectOption<Level>[] = LEVELS.map((l) => ({ value: l.value, label: this.t(l.label) }));
  protected readonly levelFilterOptions: UiSelectOption<Level | ''>[] = [{ value: '', label: this.t('Tous les niveaux') }, ...this.levelOptions];
  protected readonly channelOptions = computed<UiSelectOption<string>[]>(() => [
    { value: '', label: this.t('Tous les canaux') },
    ...(this.summary()?.channels ?? []).map((c) => ({ value: c, label: c })),
  ]);
  protected readonly settingsChannels = computed(() =>
    [...new Set([...KNOWN_CHANNELS, ...(this.summary()?.channels ?? []), ...this.excluded(), ...this.quiet()])].sort(),
  );
  protected readonly errors24h = computed(() => {
    const s = this.summary()?.last24h;
    return s ? s.error + s.critical + s.alert + s.emergency : 0;
  });

  protected readonly columns: UiTableColumn<LogEntry>[] = [
    { key: 'createdAt', header: this.t('Date'), width: '11rem' },
    { key: 'level', header: this.t('Niveau'), width: '9rem' },
    { key: 'channel', header: this.t('Canal'), width: '8rem' },
    { key: 'message', header: this.t('Message') },
    { key: 'user', header: this.t('Utilisateur'), width: '12rem', value: (e) => e.user ?? '—' },
  ];

  constructor() {
    this.queries.pipe(debounceTime(300), takeUntilDestroyed(inject(DestroyRef))).subscribe(() => this.search());
    // Droits de l'utilisateur : ergonomie seulement, chaque route de l'API les vérifie.
    this.http.get<{ user: { permissions: string[] } | null }>('/api/session').subscribe((s) => {
      this.permissions.set(new Set(s.user?.permissions ?? []));
      if (this.can(PERMISSIONS.configure)) {
        this.loadSettings();
      }
    });
    this.refresh();
  }

  protected can(permission: string): boolean {
    return this.permissions().has(permission);
  }

  protected refresh(): void {
    this.http.get<Summary>(`${API}/summary`).subscribe({ next: (s) => this.summary.set(s), error: () => this.fail() });
    this.load();
  }

  protected search(): void {
    this.page.set(1);
    this.load();
  }

  protected load(): void {
    let params = new HttpParams().set('page', this.page()).set('size', this.pageSize);
    if (this.level()) params = params.set('level', this.level());
    if (this.channel()) params = params.set('channel', this.channel());
    if (this.query().trim()) params = params.set('q', this.query().trim());
    if (this.from()) params = params.set('from', toAtom(this.from()));
    if (this.to()) params = params.set('to', toAtom(this.to()));
    this.http.get<{ items: LogEntry[]; total: number }>(`${API}/entries`, { params }).subscribe({
      next: (r) => {
        this.entries.set(r.items);
        this.total.set(r.total);
      },
      error: () => this.fail(),
    });
  }

  protected open(event: UiTableRowEvent<LogEntry>): void {
    this.http.get<LogEntry>(`${API}/entries/${encodeURIComponent(event.row.id)}`).subscribe({
      next: (entry) => this.selected.set(entry),
      error: () => this.fail(),
    });
  }

  protected purge(): void {
    const days = Math.max(0, Math.floor(Number(this.purgeDays()) || 0));
    const before = days === 0 ? null : toAtom(new Date(Date.now() - days * 86_400_000));
    this.purgeOpen.set(false);
    this.http.delete<{ deleted: number }>(`${API}/entries`, { body: { before } }).subscribe({
      next: (r) => {
        this.notice.set({ tone: 'success', text: this.t('{count} entrée(s) supprimée(s).', { count: r.deleted }) });
        this.refresh();
      },
      error: () => this.fail(),
    });
  }

  protected toggle(set: typeof this.excluded, channel: string, checked: boolean): void {
    const next = new Set(set());
    if (checked) {
      next.add(channel);
    } else {
      next.delete(channel);
    }
    set.set(next);
  }

  protected saveSettings(): void {
    this.saving.set(true);
    this.http
      .put<Settings>(`${API}/settings`, {
        minLevel: this.minLevel(),
        retentionDays: Math.floor(Number(this.retentionDays())),
        excludedChannels: [...this.excluded()],
        quietChannels: [...this.quiet()].filter((c) => !this.excluded().has(c)),
      })
      .subscribe({
        next: (s) => {
          this.apply(s);
          this.saving.set(false);
          this.notice.set({ tone: 'success', text: this.t('Réglages enregistrés (appliqués dans la minute).') });
        },
        error: () => {
          this.saving.set(false);
          this.fail(this.t('Réglages refusés : vérifiez la durée de conservation (1 à 365 jours).'));
        },
      });
  }

  protected format(value: string): string {
    return this.i18n.date(value, 'medium');
  }

  protected levelLabel(level: Level): string {
    return LEVELS.find((l) => l.value === level)?.label ?? level;
  }

  protected levelTone(level: Level): 'neutral' | 'primary' | 'success' | 'warning' | 'danger' {
    return LEVELS.find((l) => l.value === level)?.tone ?? 'neutral';
  }

  /** Contexte affiché comme texte (interpolation Angular : jamais interprété comme du HTML). */
  protected json(value: unknown): string {
    return JSON.stringify(value, null, 2);
  }

  private loadSettings(): void {
    this.http.get<Settings>(`${API}/settings`).subscribe({ next: (s) => this.apply(s), error: () => this.fail() });
  }

  private apply(s: Settings): void {
    this.settings.set(s);
    this.minLevel.set(s.minLevel);
    this.retentionDays.set(s.retentionDays);
    this.excluded.set(new Set(s.excludedChannels));
    this.quiet.set(new Set(s.quietChannels));
  }

  private fail(text = this.t('Le serveur a refusé la demande ou ne répond pas.')): void {
    this.notice.set({ tone: 'danger', text });
  }
}

/** Date au format ISO 8601 attendu par l'API (DATE_ATOM, sans millisecondes). */
function toAtom(value: string | Date): string {
  return new Date(value).toISOString().replace(/\.\d{3}Z$/, '+00:00');
}
