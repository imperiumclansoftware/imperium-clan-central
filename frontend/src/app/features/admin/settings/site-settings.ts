import { I18n, TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { UiAlert, UiButton, UiCard, UiCardHeader, UiCheckbox, UiSelect, UiSelectOption, UiTextField } from 'ic-angular-uikit';
import { AdminApiService, SiteSettings, apiError } from '../../../core/admin-api.service';
import { SiteService } from '../../../core/site.service';

@Component({
  selector: 'app-site-settings',
  imports: [TranslatePipe, FormsModule, UiCard, UiCardHeader, UiTextField, UiSelect, UiCheckbox, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <h1>{{ 'Configuration du site' | t }}</h1>
    @if (settings(); as s) {
      <form class="form" (ngSubmit)="save()">
        <ui-card appearance="outlined">
          <strong uiCardHeader>{{ 'Identité' | t }}</strong>
          <ui-text-field [label]="'Nom du site' | t" name="siteName" [(ngModel)]="siteName" [maxLength]="80" required
                         [hint]="'Affiché dans la barre du haut, la page de connexion et les titres d’onglet.' | t" />
        </ui-card>

        <ui-card appearance="outlined">
          <strong uiCardHeader>{{ 'Thèmes' | t }}</strong>
          <ui-select [label]="'Thème par défaut' | t" name="defaultTheme" [options]="themeOptions()" [(ngModel)]="defaultTheme"
                     icon="lucide:palette" [hint]="'Utilisé à la connexion et pour les membres qui n’en ont pas choisi.' | t" />
          <fieldset class="themes">
            <legend>{{ 'Thèmes proposés aux utilisateurs' | t }}</legend>
            @for (theme of s.themes; track theme.name) {
              <ui-checkbox [checked]="isAvailable(theme.name)" [disabled]="theme.name === defaultTheme()"
                           (changed)="toggle(theme.name, $event)">{{ theme.label }}</ui-checkbox>
            }
          </fieldset>
        </ui-card>

        @if (message(); as m) {
          <ui-alert [tone]="m.tone" dismissible (dismissed)="message.set(null)">{{ m.text }}</ui-alert>
        }
        <div><button uiButton type="submit" icon="lucide:save" [loading]="saving()">{{ 'Enregistrer' | t }}</button></div>
      </form>
    }
  `,
  styles: `
    .form { display: grid; gap: 1rem; max-width: 44rem; }
    .form ui-card { display: grid; }
    .themes { display: grid; gap: 0.5rem; margin: 1rem 0 0; padding: 0; border: 0; }
    .themes legend { margin-bottom: 0.5rem; font-weight: var(--ui-font-weight-medium); }
  `,
})
export class SiteSettingsPage {
  private readonly i18n = inject(I18n);
  private readonly api = inject(AdminApiService);
  private readonly site = inject(SiteService);

  protected readonly settings = signal<SiteSettings | null>(null);
  protected readonly siteName = signal('');
  protected readonly defaultTheme = signal('');
  protected readonly available = signal<ReadonlySet<string>>(new Set());
  protected readonly saving = signal(false);
  protected readonly message = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);
  protected readonly themeOptions = computed<UiSelectOption<string>[]>(() => (this.settings()?.themes ?? []).map((t) => ({ value: t.name, label: t.label })));

  constructor() {
    this.api.settings().subscribe((s) => this.apply(s));
  }

  protected isAvailable(theme: string): boolean {
    return theme === this.defaultTheme() || this.available().has(theme);
  }

  protected toggle(theme: string, checked: boolean): void {
    const next = new Set(this.available());
    if (checked) {
      next.add(theme);
    } else {
      next.delete(theme);
    }
    this.available.set(next);
  }

  protected save(): void {
    this.saving.set(true);
    const availableThemes = [...new Set([this.defaultTheme(), ...this.available()])];
    this.api.saveSettings({ siteName: this.siteName(), defaultTheme: this.defaultTheme(), availableThemes }).subscribe({
      next: async (s) => {
        this.apply(s);
        await this.site.load(); // nom et thème appliqués aussitôt
        this.saving.set(false);
        this.message.set({ tone: 'success', text: this.i18n.t('Configuration enregistrée.') });
      },
      error: (e: unknown) => {
        this.saving.set(false);
        this.message.set({ tone: 'danger', text: apiError(e, this.i18n) });
      },
    });
  }

  private apply(s: SiteSettings): void {
    this.settings.set(s);
    this.siteName.set(s.siteName);
    this.defaultTheme.set(s.defaultTheme);
    this.available.set(new Set(s.availableThemes));
  }
}
