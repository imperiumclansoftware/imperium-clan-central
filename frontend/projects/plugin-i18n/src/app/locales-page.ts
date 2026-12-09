import { HttpClient } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { UiAlert, UiButton, UiCard, UiSelect, UiSelectOption, UiTextField } from 'ic-angular-uikit';
import { I18n, TranslatePipe } from 'icc-sdk';
import { API, DOMAIN, LocaleOption, Settings, apiError } from './api';

/** Monnaies proposées dans la liste ; tout autre code ISO 4217 peut être saisi. */
const CURRENCIES = ['EUR', 'USD', 'GBP', 'CHF', 'CAD', 'JPY', 'CNY', 'BRL', 'MAD', 'XOF'];

/** Date d'exemple fixe : l'aperçu ne dépend pas de l'heure d'affichage. */
const SAMPLE_DATE = new Date(Date.UTC(2026, 6, 14, 18, 30));
const SAMPLE_AMOUNT = 1234.5;

/** Langues proposées (liste libre, le français est la langue source), langue par défaut et monnaie, avec aperçu des formats. */
@Component({
  selector: 'i18n-locales-page',
  imports: [FormsModule, TranslatePipe, UiAlert, UiButton, UiCard, UiSelect, UiTextField],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <h1>{{ 'Langues et formats' | t }}</h1>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    @if (loaded()) {
      <form (ngSubmit)="save()">
        <ui-card appearance="outlined">
          <h2>{{ 'Langues proposées' | t }}</h2>
          <p class="muted">{{ 'Chaque utilisateur choisit sa langue dans « Mon compte ». Code : ISO 639 (fr, en, de…), éventuellement suivi du pays (pt-BR).' | t }}</p>
          <ul class="locales">
            @for (l of locales(); track $index) {
              <li>
                <ui-text-field [label]="'Code' | t" [name]="'code' + $index" [ngModel]="l.code" (ngModelChange)="edit($index, { code: $event })"
                               [readonly]="l.code === source()" [maxLength]="6" />
                <ui-text-field [label]="'Nom affiché' | t" [name]="'label' + $index" [ngModel]="l.label" (ngModelChange)="edit($index, { label: $event })"
                               [maxLength]="40" [hint]="l.code === source() ? ('Langue source, toujours proposée.' | t) : ''" />
                @if (l.code !== source()) {
                  <button uiButton type="button" variant="ghost" icon="lucide:trash-2" (click)="remove($index)"
                          [attr.aria-label]="'Retirer la langue {name}' | t: { name: l.label || l.code }"></button>
                }
              </li>
            }
          </ul>
          <button uiButton type="button" variant="outline" size="sm" icon="lucide:plus" (click)="add()">{{ 'Ajouter une langue' | t }}</button>
        </ui-card>

        <ui-card appearance="outlined">
          <h2>{{ 'Formats par défaut' | t }}</h2>
          <div class="grid">
            <ui-select [label]="'Langue par défaut' | t" name="defaultLocale" [options]="defaultOptions()" [ngModel]="defaultLocale()"
                       (ngModelChange)="defaultLocale.set($event)" [hint]="'Pour les visiteurs et les membres qui n’ont pas choisi de langue.' | t" />
            <ui-select [label]="'Monnaie' | t" name="currency" [options]="currencyOptions()" [ngModel]="currencyChoice()"
                       (ngModelChange)="currencyChoice.set($event)" />
            @if (currencyChoice() === 'other') {
              <ui-text-field [label]="'Code ISO 4217' | t" name="currencyCode" [ngModel]="customCurrency()" (ngModelChange)="customCurrency.set($event.toUpperCase())"
                             [maxLength]="3" [hint]="'Trois lettres, ex. SEK.' | t" />
            }
          </div>
        </ui-card>

        <ui-card appearance="outlined">
          <h2>{{ 'Aperçu des formats' | t }}</h2>
          <table class="preview">
            <caption class="sr-only">{{ 'Date, heure et montant dans chaque langue proposée' | t }}</caption>
            <thead><tr><th scope="col">{{ 'Langue' | t }}</th><th scope="col">{{ 'Date et heure' | t }}</th><th scope="col">{{ 'Date courte' | t }}</th><th scope="col">{{ 'Montant' | t }}</th></tr></thead>
            <tbody>
              @for (p of preview(); track p.code) {
                <tr><th scope="row">{{ p.label }}</th><td [attr.lang]="p.code">{{ p.long }}</td><td [attr.lang]="p.code">{{ p.short }}</td><td [attr.lang]="p.code">{{ p.amount }}</td></tr>
              }
            </tbody>
          </table>
        </ui-card>

        <div class="actions">
          <button uiButton type="submit" icon="lucide:save" [disabled]="saving()">{{ 'Enregistrer' | t }}</button>
        </div>
      </form>
    }
  `,
  styles: `
    :host { display: grid; gap: 1rem; }
    h1 { margin: 0; }
    form { display: grid; gap: 1rem; }
    ui-card { display: block; }
    h2 { margin-block: 0 .5rem; font-size: 1.1rem; }
    .muted { color: var(--ui-color-text-muted, #9aa0aa); }
    .locales { list-style: none; padding: 0; display: grid; gap: .5rem; }
    .locales li { display: grid; gap: .75rem; grid-template-columns: minmax(6rem, 8rem) minmax(10rem, 1fr) auto; align-items: start; }
    .grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(14rem, 100%), 1fr)); }
    .preview { inline-size: 100%; border-collapse: collapse; }
    .preview th, .preview td { text-align: start; padding: .4rem .5rem; border-block-end: 1px solid var(--ui-color-border, #444); }
    .sr-only { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .actions { display: flex; justify-content: end; }
    @container (max-width: 30rem) { .locales li { grid-template-columns: 1fr; } }
  `,
})
export class LocalesPage {
  private readonly http = inject(HttpClient);
  private readonly i18n = inject(I18n);
  private readonly t = this.i18n.scope(DOMAIN);

  protected readonly loaded = signal(false);
  protected readonly saving = signal(false);
  protected readonly source = signal('fr');
  protected readonly locales = signal<LocaleOption[]>([]);
  protected readonly defaultLocale = signal('fr');
  protected readonly currencyChoice = signal('EUR');
  protected readonly customCurrency = signal('');
  protected readonly notice = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);

  protected readonly currency = computed(() => (this.currencyChoice() === 'other' ? this.customCurrency() : this.currencyChoice()));
  protected readonly defaultOptions = computed<UiSelectOption<string>[]>(() =>
    this.locales().filter((l) => isLocale(l.code)).map((l) => ({ value: l.code, label: `${l.label || l.code} (${l.code})` })),
  );
  protected readonly currencyOptions = computed<UiSelectOption<string>[]>(() => [
    ...CURRENCIES.map((c) => ({ value: c, label: `${c} — ${currencyName(this.i18n.locale(), c)}` })),
    { value: 'other', label: this.t('Autre…') },
  ]);
  protected readonly preview = computed(() =>
    this.locales()
      .filter((l) => isLocale(l.code))
      .map((l) => ({
        code: l.code,
        label: l.label || l.code,
        long: safe(() => new Intl.DateTimeFormat(l.code, { dateStyle: 'full', timeStyle: 'short', timeZone: 'UTC' }).format(SAMPLE_DATE)),
        short: safe(() => new Intl.DateTimeFormat(l.code, { dateStyle: 'short', timeZone: 'UTC' }).format(SAMPLE_DATE)),
        amount: safe(() => new Intl.NumberFormat(l.code, { style: 'currency', currency: this.currency() }).format(SAMPLE_AMOUNT)),
      })),
  );

  constructor() {
    this.http.get<Settings>(`${API}/settings`).subscribe({
      next: (s) => this.apply(s),
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.t) }),
    });
  }

  protected edit(index: number, change: Partial<LocaleOption>): void {
    this.locales.update((list) => list.map((l, i) => (i === index ? { ...l, ...change } : l)));
  }

  protected add(): void {
    this.locales.update((list) => [...list, { code: '', label: '' }]);
  }

  protected remove(index: number): void {
    const removed = this.locales()[index];
    this.locales.update((list) => list.filter((_, i) => i !== index));
    if (removed?.code === this.defaultLocale()) {
      this.defaultLocale.set(this.source());
    }
  }

  protected save(): void {
    const locales = this.locales()
      .map((l) => ({ code: l.code.trim(), label: l.label.trim() || autoLabel(l.code.trim()) }))
      .filter((l) => l.code !== '');
    const invalid = locales.find((l) => !isLocale(l.code));
    if (invalid) {
      this.notice.set({ tone: 'danger', text: this.t('Code de langue invalide : {code}.', { code: invalid.code }) });
      return;
    }
    this.saving.set(true);
    this.http.put<Settings>(`${API}/settings`, { defaultLocale: this.defaultLocale(), currency: this.currency(), locales }).subscribe({
      next: (s) => {
        this.saving.set(false);
        this.apply(s);
        this.notice.set({ tone: 'success', text: this.t('Langues et formats enregistrés.') });
        void this.i18n.load();
      },
      error: (e: unknown) => {
        this.saving.set(false);
        this.notice.set({ tone: 'danger', text: apiError(e, this.t) });
      },
    });
  }

  private apply(s: Settings): void {
    this.source.set(s.sourceLocale);
    this.locales.set([...s.locales]);
    this.defaultLocale.set(s.defaultLocale);
    this.currencyChoice.set(CURRENCIES.includes(s.currency) ? s.currency : 'other');
    this.customCurrency.set(CURRENCIES.includes(s.currency) ? '' : s.currency);
    this.loaded.set(true);
  }
}

function isLocale(code: string): boolean {
  return /^[a-z]{2,3}(-[A-Z]{2})?$/.test(code);
}

/** Nom de la langue dans cette langue (ex. « English », « Deutsch »), proposé si le nom affiché est vide. */
function autoLabel(code: string): string {
  if (!isLocale(code)) {
    return code;
  }
  const name = safe(() => new Intl.DisplayNames([code], { type: 'language' }).of(code) ?? code);
  return name === '—' ? code : name.charAt(0).toLocaleUpperCase(code) + name.slice(1);
}

function currencyName(locale: string, code: string): string {
  return safe(() => new Intl.DisplayNames([locale], { type: 'currency' }).of(code) ?? code);
}

function safe(format: () => string): string {
  try {
    return format();
  } catch {
    return '—';
  }
}
