import { I18n, TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { UiAlert, UiButton, UiCard, UiCardHeader, UiSelect, UiSelectOption, UiTextField } from 'ic-angular-uikit';
import { AdminApiService, apiError } from '../../core/admin-api.service';
import { AuthService } from '../../core/auth.service';
import { SiteService } from '../../core/site.service';

/** Préférences de l'utilisateur : nom affiché, thème et langue (parmi ceux proposés par le site). */
@Component({
  selector: 'app-account',
  imports: [TranslatePipe, FormsModule, UiCard, UiCardHeader, UiTextField, UiSelect, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <h1>{{ 'Mon compte' | t }}</h1>
    <ui-card appearance="outlined" class="card">
      <strong uiCardHeader>{{ 'Préférences' | t }}</strong>
      <form class="form" (ngSubmit)="save()">
        <ui-text-field [label]="'Adresse e-mail' | t" [value]="auth.currentUser()?.email ?? ''" readonly />
        <ui-text-field [label]="'Nom affiché' | t" name="displayName" [(ngModel)]="displayName" [maxLength]="80"
                       [hint]="'Visible par les autres membres. Vide = votre adresse e-mail.' | t" />
        <ui-select [label]="'Thème' | t" name="theme" [options]="themes()" [(ngModel)]="theme" icon="lucide:palette" />
        @if (i18n.locales().length > 1) {
          <ui-select [label]="'Langue' | t" name="locale" [options]="locales()" [(ngModel)]="locale" icon="lucide:languages"
                     [hint]="'La page est rechargée pour appliquer la langue.' | t" />
        }
        @if (message(); as m) {
          <ui-alert [tone]="m.tone">{{ m.text }}</ui-alert>
        }
        <button uiButton type="submit" icon="lucide:save" [loading]="saving()">{{ 'Enregistrer' | t }}</button>
      </form>
    </ui-card>
  `,
  styles: `
    .card { max-width: 36rem; }
    .form { display: grid; gap: 1rem; justify-items: start; }
    .form > ui-text-field, .form > ui-select, .form > ui-alert { justify-self: stretch; }
  `,
})
export class Account {
  protected readonly i18n = inject(I18n);
  protected readonly auth = inject(AuthService);
  private readonly site = inject(SiteService);
  private readonly api = inject(AdminApiService);

  protected readonly displayName = signal(this.auth.currentUser()?.displayName === this.auth.currentUser()?.email ? '' : (this.auth.currentUser()?.displayName ?? ''));
  /** '' = thème par défaut du site */
  protected readonly theme = signal(this.auth.currentUser()?.theme ?? '');
  /** '' = langue par défaut du site */
  protected readonly locale = signal(this.auth.currentUser()?.locale ?? '');
  protected readonly saving = signal(false);
  protected readonly message = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);
  protected readonly themes = computed<UiSelectOption<string>[]>(() => {
    const site = this.site.site();
    const label = site.themes.find((t) => t.name === site.defaultTheme)?.label ?? site.defaultTheme;
    return [{ value: '', label: this.i18n.t('Thème du site ({theme})', { theme: label }) }, ...site.themes.map((t) => ({ value: t.name, label: t.label }))];
  });

  protected readonly locales = computed<UiSelectOption<string>[]>(() => {
    const locales = this.i18n.locales();
    const label = locales.find((l) => l.code === this.i18n.defaultLocale())?.label ?? this.i18n.defaultLocale();
    return [{ value: '', label: this.i18n.t('Langue du site ({language})', { language: label }) }, ...locales.map((l) => ({ value: l.code, label: l.label }))];
  });

  protected save(): void {
    this.saving.set(true);
    const localeChanged = this.locale() !== (this.auth.currentUser()?.locale ?? '');
    this.api.savePreferences({ theme: this.theme() || null, displayName: this.displayName(), locale: this.locale() }).subscribe({
      next: (result) => {
        if (localeChanged) {
          this.i18n.rememberLocale(this.locale()); // même choix hors connexion dans ce navigateur
          location.reload(); // les textes et formats de toute l'application changent : rechargement complet
          return;
        }
        this.auth.patch(result); // applique le thème immédiatement (SiteService)
        this.saving.set(false);
        this.message.set({ tone: 'success', text: this.i18n.t('Préférences enregistrées.') });
      },
      error: (e: unknown) => {
        this.saving.set(false);
        this.message.set({ tone: 'danger', text: apiError(e, this.i18n) });
      },
    });
  }
}
