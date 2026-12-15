import { HttpClient, HttpParams } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { UiAlert, UiBadge, UiButton, UiCard, UiSelect, UiSelectOption, UiTextField, UiTextarea } from 'ic-angular-uikit';
import { I18n, TranslatePipe, i18nKey } from 'icc-sdk';
import { Subject, debounceTime } from 'rxjs';
import { API, DOMAIN, DomainStats, ORIGIN_LABELS, Origin, Overview, StringItem, StringPage, apiError } from './api';

type Filter = 'missing' | 'translated' | 'all';

const FILTERS: readonly { readonly value: Filter; readonly label: string }[] = [
  { value: 'missing', label: i18nKey('Manquantes') },
  { value: 'translated', label: i18nKey('Traduites') },
  { value: 'all', label: i18nKey('Toutes') },
];

const PAGE_SIZE = 25;

/** Outil de traduction : chaînes rangées par domaine (cœur puis un domaine par plugin), filtre des manquantes. */
@Component({
  selector: 'i18n-strings-page',
  imports: [FormsModule, TranslatePipe, UiAlert, UiBadge, UiButton, UiCard, UiSelect, UiTextField, UiTextarea],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="head">
      <div>
        <h1>{{ 'Traductions' | t }}</h1>
        <p class="muted">{{ 'Le texte source est en français. Une traduction vide affiche le texte source.' | t }}</p>
      </div>
      @if (localeOptions().length > 0) {
        <ui-select class="locale" [label]="'Langue cible' | t" name="locale" [options]="localeOptions()" [ngModel]="locale()"
                   (ngModelChange)="selectLocale($event)" />
      }
    </header>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    @if (overview(); as o) {
      @if (o.locales.length === 0) {
        <ui-alert tone="info">{{ 'Aucune langue cible : ajoutez-en une dans « Langues et formats ».' | t }}</ui-alert>
      } @else {
        <section [attr.aria-label]="'Domaines' | t">
          <ul class="domains">
            @for (d of o.domains; track d.domain) {
              <li>
                <button type="button" class="domain" [class.domain--active]="d.domain === domain()" [attr.aria-pressed]="d.domain === domain()"
                        (click)="selectDomain(d.domain === domain() ? '' : d.domain)">
                  <span class="domain__name">{{ d.name }}</span>
                  <code class="domain__id">{{ d.domain }}</code>
                  <span class="bar" role="progressbar" [attr.aria-valuenow]="percent(d)" aria-valuemin="0" aria-valuemax="100"
                        [attr.aria-label]="'Avancement de {name}' | t: { name: d.name }">
                    <span class="bar__fill" [style.width.%]="percent(d)"></span>
                  </span>
                  <span class="domain__stats">
                    {{ '{done} / {total} traduites' | t: { done: d.translated, total: d.total } }}
                    @if (d.missing > 0) {
                      <ui-badge tone="warning" pill>{{ '{count} manquante(s)' | t: { count: d.missing } }}</ui-badge>
                    } @else if (d.total > 0) {
                      <ui-badge tone="success" pill>{{ 'Complet' | t }}</ui-badge>
                    }
                  </span>
                </button>
              </li>
            }
          </ul>
        </section>

        @if (overview()) {
          <section class="strings" [attr.aria-label]="heading()">
            <h2>{{ heading() }}</h2>
            <form class="filters" (ngSubmit)="reload()">
              <ui-select [label]="'Plugin' | t" name="domain" [options]="domainOptions()" [ngModel]="domain()" (ngModelChange)="selectDomain($event)" />
              <ui-select [label]="'Afficher' | t" name="filter" [options]="filterOptions()" [ngModel]="filter()" (ngModelChange)="selectFilter($event)" />
              <ui-text-field [label]="'Rechercher' | t" name="q" type="search" prefixIcon="fa:magnifying-glass" clearable [ngModel]="query()"
                             (ngModelChange)="query.set($event); queries.next($event)" [hint]="'Texte source ou traduction' | t" />
            </form>

            @if (strings(); as list) {
              <p class="muted" aria-live="polite">{{ '{count} chaîne(s)' | t: { count: list.total } }}</p>
              <ol class="items">
                @for (item of list.items; track key(item)) {
                  <li>
                    <ui-card appearance="outlined">
                      <div class="item">
                        <div class="item__source">
                          <span class="label">{{ 'Texte source' | t }}</span>
                          @if (domain() === '') {
                            <ui-badge appearance="outline" pill>{{ item.domainName ?? item.domain }}</ui-badge>
                          }
                          <p lang="fr">{{ item.source }}</p>
                          @if (item.placeholders?.length) {
                            <small class="muted">{{ 'Paramètres à conserver : {names}' | t: { names: braces(item.placeholders!) } }}</small>
                          }
                        </div>
                        <div class="item__target">
                          <ui-textarea [label]="'Traduction ({locale})' | t: { locale: locale() }" [rows]="2" autoResize [maxLength]="2000"
                                       [value]="draft(item)" (valueChange)="setDraft(item, $event)" [attr.lang]="locale()"
                                       [placeholder]="'Saisir la traduction…' | t" />
                          <div class="item__actions">
                            @if (item.origin; as origin) {
                              <ui-badge [tone]="originTone(origin)" pill>{{ originLabel(origin) | t }}</ui-badge>
                            } @else {
                              <ui-badge tone="warning" pill>{{ 'Manquante' | t }}</ui-badge>
                            }
                            @if (item.updatedBy) {
                              <small class="muted">{{ '{who}, {when}' | t: { who: item.updatedBy, when: i18n.date(item.updatedAt, 'short') } }}</small>
                            }
                            <span class="spacer"></span>
                            @if (item.origin === 'manual' || item.origin === 'market') {
                              <button uiButton variant="ghost" size="sm" icon="fa:xmark" (click)="save(item, '')"
                                      [attr.aria-label]="'Effacer la traduction de l’instance pour : {source}' | t: { source: item.source }">
                                {{ (item.packaged ? 'Revenir au paquet' : 'Effacer') | t }}
                              </button>
                            }
                            <button uiButton size="sm" icon="fa:floppy-disk" [disabled]="!changed(item) || saving() === key(item)" (click)="save(item, draft(item))">
                              {{ 'Enregistrer' | t }}
                            </button>
                          </div>
                        </div>
                      </div>
                    </ui-card>
                  </li>
                } @empty {
                  <li class="muted">{{ (filter() === 'missing' ? 'Aucune chaîne manquante : ce domaine est entièrement traduit.' : 'Aucune chaîne ne correspond.') | t }}</li>
                }
              </ol>
              @if (pages() > 1) {
                <nav class="pager" [attr.aria-label]="'Pages' | t">
                  <button uiButton variant="outline" size="sm" icon="fa:arrow-up" [disabled]="page() <= 1" (click)="goTo(page() - 1)">{{ 'Précédente' | t }}</button>
                  <span>{{ 'Page {page} sur {pages}' | t: { page: page(), pages: pages() } }}</span>
                  <button uiButton variant="outline" size="sm" icon="fa:arrow-down" [disabled]="page() >= pages()" (click)="goTo(page() + 1)">{{ 'Suivante' | t }}</button>
                </nav>
              }
            }
          </section>
        }
      }
    }
  `,
  styles: `
    :host { display: block; }
    .head { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: 1rem; margin-block-end: 1rem; }
    .head h1 { margin: 0; }
    .locale { min-inline-size: 12rem; }
    .muted { color: var(--ui-color-text-muted, #9aa0aa); }
    .domains { list-style: none; padding: 0; margin: 0 0 1.5rem; display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(min(16rem, 100%), 1fr)); }
    .domain { inline-size: 100%; display: grid; gap: .35rem; text-align: start; padding: .75rem 1rem; border-radius: .5rem; cursor: pointer;
      border: 1px solid var(--ui-color-border, #444); background: var(--ui-color-surface, transparent); color: inherit; font: inherit; }
    .domain:hover, .domain:focus-visible { border-color: var(--ui-color-primary, #c9a227); }
    .domain--active { border-color: var(--ui-color-primary, #c9a227); box-shadow: inset 0 0 0 1px var(--ui-color-primary, #c9a227); }
    .domain__name { font-weight: 600; }
    .domain__id { font-size: .8rem; opacity: .75; }
    .domain__stats { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; font-size: .9rem; }
    .bar { display: block; block-size: .4rem; border-radius: 1rem; background: var(--ui-color-border, #444); overflow: hidden; }
    .bar__fill { display: block; block-size: 100%; background: var(--ui-color-primary, #c9a227); }
    .filters { display: flex; flex-wrap: wrap; gap: 1rem; align-items: start; }
    .filters > * { flex: 1 1 14rem; }
    .items { list-style: none; padding: 0; display: grid; gap: .75rem; }
    .items ui-card { display: block; }
    .item { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(18rem, 100%), 1fr)); }
    .item__source p { margin: .25rem 0; white-space: pre-wrap; overflow-wrap: anywhere; }
    .label { font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; opacity: .75; }
    .item__actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-block-start: .5rem; }
    .spacer { flex: 1; }
    .pager { display: flex; align-items: center; justify-content: center; gap: 1rem; margin-block: 1rem; }
  `,
})
export class StringsPage {
  private readonly http = inject(HttpClient);
  protected readonly i18n = inject(I18n);
  private readonly t = this.i18n.scope(DOMAIN);

  protected readonly overview = signal<Overview | null>(null);
  protected readonly strings = signal<StringPage | null>(null);
  protected readonly locale = signal('');
  /** '' = tous les domaines (cœur et plugins) */
  protected readonly domain = signal('');
  protected readonly filter = signal<Filter>('missing');
  protected readonly query = signal('');
  protected readonly page = signal(1);
  protected readonly saving = signal<string | null>(null);
  protected readonly notice = signal<{ tone: 'success' | 'danger' | 'info'; text: string } | null>(null);
  /** Numéros de la dernière requête : une réponse plus ancienne arrivée en retard est ignorée. */
  private overviewRequest = 0;
  private stringsRequest = 0;
  private readonly drafts = signal<ReadonlyMap<string, string>>(new Map());
  protected readonly queries = new Subject<string>();

  protected readonly localeOptions = computed<UiSelectOption<string>[]>(() =>
    (this.overview()?.locales ?? []).map((l) => ({ value: l.code, label: `${l.label} (${l.code})` })),
  );
  protected readonly filterOptions = computed<UiSelectOption<Filter>[]>(() => FILTERS.map((f) => ({ value: f.value, label: this.t(f.label) })));
  protected readonly current = computed(() => this.overview()?.domains.find((d) => d.domain === this.domain()) ?? null);
  protected readonly domainOptions = computed<UiSelectOption<string>[]>(() => [
    { value: '', label: this.t('Tous (cœur et plugins)') },
    ...(this.overview()?.domains ?? []).map((d) => ({ value: d.domain, label: `${d.name} (${d.domain})` })),
  ]);
  protected readonly heading = computed(() => {
    const current = this.current();
    return current ? this.t('Chaînes de {name}', { name: current.name }) : this.t('Chaînes du cœur et de tous les plugins');
  });
  protected readonly pages = computed(() => Math.max(1, Math.ceil((this.strings()?.total ?? 0) / PAGE_SIZE)));

  constructor() {
    this.queries.pipe(debounceTime(300), takeUntilDestroyed(inject(DestroyRef))).subscribe(() => this.reload());
    this.loadOverview(true);
  }

  protected selectLocale(locale: string): void {
    this.locale.set(locale);
    this.loadOverview(true);
  }

  protected selectDomain(domain: string): void {
    this.domain.set(domain);
    this.reload();
  }

  protected selectFilter(filter: Filter): void {
    this.filter.set(filter);
    this.reload();
  }

  protected reload(): void {
    this.page.set(1);
    this.loadStrings();
  }

  protected goTo(page: number): void {
    this.page.set(page);
    this.loadStrings();
  }

  protected readonly key = key;

  protected percent(d: DomainStats): number {
    return d.total === 0 ? 100 : Math.round((d.translated / d.total) * 100);
  }

  protected braces(names: readonly string[]): string {
    return names.map((n) => `{${n}}`).join(', ');
  }

  protected draft(item: StringItem): string {
    return this.drafts().get(key(item)) ?? item.translation;
  }

  protected setDraft(item: StringItem, value: string): void {
    this.drafts.update((m) => new Map(m).set(key(item), value));
  }

  protected changed(item: StringItem): boolean {
    const draft = this.drafts().get(key(item));
    return draft !== undefined && draft.trim() !== '' && draft.trim() !== item.translation;
  }

  protected originLabel(origin: Origin): string {
    return ORIGIN_LABELS[origin];
  }

  protected originTone(origin: Origin): 'primary' | 'success' | 'neutral' {
    return origin === 'manual' ? 'primary' : origin === 'market' ? 'success' : 'neutral';
  }

  protected save(item: StringItem, translation: string): void {
    this.saving.set(key(item));
    this.http
      .put<StringItem>(`${API}/strings`, { domain: item.domain, locale: this.locale(), source: item.source, translation })
      .subscribe({
        next: (saved) => {
          this.saving.set(null);
          this.drafts.update((m) => {
            const next = new Map(m);
            next.delete(key(item));
            return next;
          });
          this.strings.update((p) =>
            p ? { ...p, items: p.items.map((i) => (key(i) === key(item) ? { ...i, ...saved, updatedAt: null, updatedBy: null } : i)) } : p,
          );
          this.notice.set({ tone: 'success', text: translation === '' ? this.t('Traduction effacée.') : this.t('Traduction enregistrée.') });
          this.loadOverview(false);
        },
        error: (e: unknown) => {
          this.saving.set(null);
          this.notice.set({ tone: 'danger', text: apiError(e, this.t) });
        },
      });
  }

  private loadOverview(withStrings: boolean): void {
    const params = new HttpParams().set('locale', this.locale());
    const request = ++this.overviewRequest;
    this.http.get<Overview>(`${API}/overview`, { params }).subscribe({
      next: (o) => {
        if (request !== this.overviewRequest) {
          return;
        }
        this.overview.set(o);
        this.locale.set(o.locale);
        if (this.domain() !== '' && !o.domains.some((d) => d.domain === this.domain())) {
          this.domain.set('');
        }
        if (withStrings && o.locale !== '') {
          this.reload();
        }
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.t) }),
    });
  }

  private loadStrings(): void {
    const params = new HttpParams()
      .set('domain', this.domain())
      .set('locale', this.locale())
      .set('filter', this.filter())
      .set('q', this.query())
      .set('page', this.page())
      .set('size', PAGE_SIZE);
    const request = ++this.stringsRequest;
    this.http.get<StringPage>(`${API}/strings`, { params }).subscribe({
      next: (p) => {
        if (request !== this.stringsRequest) {
          return;
        }
        this.drafts.set(new Map());
        this.strings.set(p);
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.t) }),
    });
  }
}

/** Clé d'une chaîne : la même source peut exister dans plusieurs domaines. */
function key(item: StringItem): string {
  return `${item.domain}\n${item.source}`;
}
