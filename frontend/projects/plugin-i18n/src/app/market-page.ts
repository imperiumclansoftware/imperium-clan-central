import { HttpClient, HttpParams } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { UiAlert, UiBadge, UiButton, UiCard, UiCell, UiSelect, UiSelectOption, UiTable, UiTableColumn, UiTableEmpty } from 'ic-angular-uikit';
import { I18n, TranslatePipe } from 'icc-sdk';
import { API, Contribution, ContributionStatus, DOMAIN, MarketOverview, Pack, STATUS_LABELS, apiError } from './api';

/**
 * Partage des traductions via le market : envoi des traductions saisies sur l'instance à la modération,
 * import des paquets validés (une traduction saisie à la main n'est jamais remplacée).
 */
@Component({
  selector: 'i18n-market-page',
  imports: [FormsModule, TranslatePipe, UiAlert, UiBadge, UiButton, UiCard, UiCell, UiSelect, UiTable, UiTableEmpty],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="head">
      <h1>{{ 'Traductions sur le market' | t }}</h1>
      <button uiButton variant="outline" icon="lucide:refresh-cw" (click)="load()">{{ 'Actualiser' | t }}</button>
    </header>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    @if (data(); as d) {
      @if (d.error) {
        <ui-alert tone="warning">{{ 'Market indisponible : {error}' | t: { error: d.error } }}</ui-alert>
      }

      <ui-card appearance="outlined">
        <h2>{{ 'Partager les traductions de l’instance' | t }}</h2>
        <p class="muted">
          {{ 'Les traductions saisies sur cette instance sont envoyées à la modération du market. Une fois acceptées, elles sont proposées à toutes les instances.' | t }}
        </p>
        @if (!d.tokenConfigured) {
          <ui-alert tone="info">{{ 'Partage désactivé : l’administrateur du serveur doit configurer le jeton d’instance ICC_MARKETPLACE_TOKEN (fourni par le market).' | t }}</ui-alert>
        } @else if (d.locales.length === 0) {
          <ui-alert tone="info">{{ 'Aucune langue cible : ajoutez-en une dans « Langues et formats ».' | t }}</ui-alert>
        } @else {
          <form class="push" (ngSubmit)="push()">
            <ui-select [label]="'Domaine' | t" name="domain" [options]="domainOptions()" [(ngModel)]="pushDomain" />
            <ui-select [label]="'Langue' | t" name="locale" [options]="localeOptions()" [(ngModel)]="pushLocale" />
            <button uiButton type="submit" icon="lucide:upload" [disabled]="busy()">{{ 'Envoyer à la modération' | t }}</button>
          </form>
        }
      </ui-card>

      <ui-card appearance="outlined">
        <h2>{{ 'Paquets validés disponibles' | t }}</h2>
        <p class="muted">{{ 'Seuls les paquets des domaines présents sur cette instance sont listés.' | t }}</p>
        <ui-table [data]="d.packs" [columns]="packColumns()" [caption]="'Paquets de traductions validés' | t" dense>
          <ng-template uiCell="name" [uiCellOf]="d.packs" let-p>{{ p.name }} <code class="muted">{{ p.domain }}</code></ng-template>
          <ng-template uiCell="actions" [uiCellOf]="d.packs" let-p>
            <button uiButton size="sm" variant="outline" icon="lucide:download" [disabled]="busy()" (click)="pull(p)"
                    [attr.aria-label]="'Importer {name} ({locale})' | t: { name: p.name, locale: p.locale }">{{ 'Importer' | t }}</button>
          </ng-template>
          <ng-template uiTableEmpty><p>{{ 'Aucun paquet validé pour le moment.' | t }}</p></ng-template>
        </ui-table>
      </ui-card>

      <ui-card appearance="outlined">
        <h2>{{ 'Envois de cette instance' | t }}</h2>
        <ui-table [data]="d.contributions" [columns]="contributionColumns()" [caption]="'Envois à la modération' | t" dense>
          <ng-template uiCell="status" [uiCellOf]="d.contributions" let-c>
            <ui-badge [tone]="tone(c.status)" pill>{{ statusLabel(c.status) | t }}</ui-badge>
            @if (c.reason) { <small class="muted block">{{ c.reason }}</small> }
          </ng-template>
          <ng-template uiTableEmpty><p>{{ 'Aucun envoi.' | t }}</p></ng-template>
        </ui-table>
      </ui-card>
    }
  `,
  styles: `
    :host { display: grid; gap: 1rem; }
    .head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
    .head h1 { margin: 0; }
    ui-card { display: block; }
    h2 { margin-block: 0 .5rem; font-size: 1.1rem; }
    .muted { color: var(--ui-color-text-muted, #9aa0aa); }
    .block { display: block; }
    .push { display: flex; flex-wrap: wrap; gap: 1rem; align-items: end; }
    .push ui-select { flex: 1 1 14rem; }
  `,
})
export class MarketPage {
  private readonly http = inject(HttpClient);
  private readonly i18n = inject(I18n);
  private readonly t = this.i18n.scope(DOMAIN);

  protected readonly data = signal<MarketOverview | null>(null);
  protected readonly busy = signal(false);
  protected readonly notice = signal<{ tone: 'success' | 'danger' | 'info'; text: string } | null>(null);
  protected pushDomain = 'core';
  protected pushLocale = '';

  protected readonly domainOptions = computed<UiSelectOption<string>[]>(() =>
    (this.data()?.domains ?? []).map((d) => ({ value: d.domain, label: `${d.name} (${d.domain})` })),
  );
  protected readonly localeOptions = computed<UiSelectOption<string>[]>(() =>
    (this.data()?.locales ?? []).map((l) => ({ value: l.code, label: `${l.label} (${l.code})` })),
  );
  protected readonly packColumns = computed<UiTableColumn<Pack>[]>(() => [
    { key: 'name', header: this.t('Domaine') },
    { key: 'locale', header: this.t('Langue') },
    { key: 'version', header: this.t('Version') },
    { key: 'count', header: this.t('Chaînes'), value: (p) => this.i18n.number(p.count) },
    { key: 'updatedAt', header: this.t('Mis à jour'), value: (p) => this.i18n.date(p.updatedAt, 'shortDate') },
    { key: 'actions', header: this.t('Actions') },
  ]);
  protected readonly contributionColumns = computed<UiTableColumn<Contribution>[]>(() => [
    { key: 'createdAt', header: this.t('Date'), value: (c) => this.i18n.date(c.createdAt, 'short') },
    { key: 'name', header: this.t('Domaine') },
    { key: 'locale', header: this.t('Langue') },
    { key: 'count', header: this.t('Chaînes'), value: (c) => this.i18n.number(c.count) },
    { key: 'submittedBy', header: this.t('Par'), value: (c) => c.submittedBy ?? '—' },
    { key: 'status', header: this.t('État') },
  ]);

  constructor() {
    this.load();
  }

  protected load(): void {
    this.http.get<MarketOverview>(`${API}/market`, { params: new HttpParams() }).subscribe({
      next: (d) => {
        this.data.set(d);
        if (!d.locales.some((l) => l.code === this.pushLocale)) {
          this.pushLocale = d.locales[0]?.code ?? '';
        }
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.t) }),
    });
  }

  protected statusLabel(status: ContributionStatus): string {
    return STATUS_LABELS[status];
  }

  protected tone(status: ContributionStatus): 'warning' | 'success' | 'danger' {
    return status === 'accepted' ? 'success' : status === 'rejected' ? 'danger' : 'warning';
  }

  protected push(): void {
    this.busy.set(true);
    this.http.post<{ count: number }>(`${API}/market/push`, { domain: this.pushDomain, locale: this.pushLocale }).subscribe({
      next: (r) => {
        this.busy.set(false);
        this.notice.set({ tone: 'success', text: this.t('{count} traduction(s) envoyée(s) à la modération du market.', { count: r.count }) });
        this.load();
      },
      error: (e: unknown) => {
        this.busy.set(false);
        this.notice.set({ tone: 'danger', text: apiError(e, this.t) });
      },
    });
  }

  protected pull(pack: Pack): void {
    this.busy.set(true);
    this.http.post<{ imported: number; skipped: number }>(`${API}/market/pull`, { domain: pack.domain, locale: pack.locale }).subscribe({
      next: (r) => {
        this.busy.set(false);
        this.notice.set({
          tone: 'success',
          text: this.t('{imported} traduction(s) importée(s), {skipped} ignorée(s) (chaînes absentes ou paramètres différents).', r),
        });
        void this.i18n.load();
      },
      error: (e: unknown) => {
        this.busy.set(false);
        this.notice.set({ tone: 'danger', text: apiError(e, this.t) });
      },
    });
  }
}
