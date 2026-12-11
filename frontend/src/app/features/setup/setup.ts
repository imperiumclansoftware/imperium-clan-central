import { I18n, TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { AbstractControl, FormBuilder, ReactiveFormsModule, ValidationErrors, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { Observable, firstValueFrom, map } from 'rxjs';
import { UiAlert, UiButton, UiCard, UiCheckbox, UiTextField } from 'ic-angular-uikit';
import { MarketChoice, MarketProbe, MarketplacePicker } from '../marketplace/marketplace-picker';
import { apiError } from '../../core/admin-api.service';
import { AuthService } from '../../core/auth.service';
import { sessionLoader } from '../../core/session';

const sameAs = (other: string) => (control: AbstractControl): ValidationErrors | null =>
  control.value === control.parent?.get(other)?.value ? null : { mismatch: true };

/**
 * Installation : création du premier administrateur, possible tant qu'aucun compte n'existe.
 * Le code d'installation est affiché dans les journaux du conteneur (`docker compose logs`).
 */
@Component({
  selector: 'app-setup',
  imports: [TranslatePipe, ReactiveFormsModule, UiCard, UiTextField, UiButton, UiAlert, UiCheckbox, MarketplacePicker],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-card class="setup">
      <h1 class="setup__title">{{ 'Installation' | t }}</h1>
      <p class="setup__intro">{{ 'Créez le compte du premier administrateur. Le code d’installation est affiché dans les journaux du serveur (docker compose logs).' | t }}</p>
      <form [formGroup]="form" (ngSubmit)="submit()" class="setup__form">
        <ui-text-field [label]="'Code d’installation' | t" formControlName="code" autocomplete="off" required placeholder="XXXX-XXXX-XXXX-XXXX" />
        <ui-text-field [label]="'Adresse e-mail' | t" type="email" formControlName="email" autocomplete="username" required [maxLength]="180" />
        <ui-text-field [label]="'Nom affiché' | t" formControlName="displayName" autocomplete="name" [maxLength]="80" />
        <ui-text-field [label]="'Mot de passe' | t" type="password" formControlName="password" autocomplete="new-password" required
                       [hint]="'12 caractères au moins, robuste et non compromis.' | t" />
        <ui-text-field [label]="'Confirmation du mot de passe' | t" type="password" formControlName="confirm" autocomplete="new-password" required
                       [error]="form.controls.confirm.touched && form.controls.confirm.hasError('mismatch') ? ('Les mots de passe ne correspondent pas.' | t) : null" />
        <fieldset class="setup__market">
          <legend>{{ 'Market' | t }}</legend>
          @if (marketplace(); as market) {
            @if (!later()) {
              <app-marketplace-picker [locked]="market.locked" [url]="market.url ?? ''" [tester]="tester"
                                      [blocked]="codeValue().trim() ? null : ('Saisissez d’abord le code d’installation.' | t)"
                                      (choice)="choice.set($event)" />
            }
            @if (!market.locked) {
              <ui-checkbox [checked]="later()" (changed)="later.set($event)"
                           [description]="'Les plugins ne pourront pas être installés avant : Administration → Plugins → Market.' | t">
                {{ 'Configurer le market plus tard' | t }}
              </ui-checkbox>
            }
          }
        </fieldset>
        @if (error(); as message) {
          <ui-alert tone="danger">{{ message }}</ui-alert>
        }
        <button uiButton type="submit" block [loading]="pending()" [disabled]="form.invalid || pending() || !marketReady()">{{ 'Créer l’administrateur' | t }}</button>
      </form>
    </ui-card>
  `,
  styles: `
    :host { display: block; width: min(34rem, 100%); }
    .setup__title { margin: 0 0 0.75rem; text-align: center; font-family: var(--ui-font-display, inherit); }
    .setup__intro { margin: 0 0 1.25rem; color: var(--ui-color-text-muted, inherit); }
    .setup__form { display: grid; gap: 1rem; }
    .setup__market { display: grid; gap: 0.75rem; margin: 0.5rem 0 0; padding: 1rem; border: 1px solid var(--ui-color-border, rgba(255, 255, 255, 0.12)); border-radius: 0.5rem; }
    .setup__market legend { padding: 0 0.4rem; font-weight: 600; }
  `,
})
export class Setup {
  private readonly auth = inject(AuthService);
  private readonly i18n = inject(I18n);
  private readonly session = sessionLoader();
  private readonly router = inject(Router);

  protected readonly error = signal<string | null>(null);
  protected readonly pending = signal(false);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    code: ['', [Validators.required, Validators.maxLength(64)]],
    email: ['', [Validators.required, Validators.email, Validators.maxLength(180)]],
    displayName: ['', Validators.maxLength(80)],
    password: ['', [Validators.required, Validators.minLength(12)]],
    confirm: ['', [Validators.required, sameAs('password')]],
  });

  /** Market imposé par le serveur, ou à choisir ; null pendant le chargement. */
  protected readonly marketplace = toSignal(this.auth.setupState().pipe(map((state) => state.marketplace ?? { url: null, locked: false })), { initialValue: null });
  protected readonly choice = signal<MarketChoice | null>(null);
  protected readonly later = signal(false);
  protected readonly codeValue = toSignal(this.form.controls.code.valueChanges, { initialValue: '' });
  /** Market testé (ou imposé par le serveur, ou reporté) : condition pour créer l'administrateur. */
  protected readonly marketReady = computed(() => this.later() || this.choice() !== null || this.marketplace()?.locked === true);
  protected readonly tester = (url: string): Observable<MarketProbe> => this.auth.testSetupMarketplace(this.form.controls.code.value, url);

  constructor() {
    this.form.controls.password.valueChanges.subscribe(() => this.form.controls.confirm.updateValueAndValidity({ emitEvent: false }));
  }

  protected submit(): void {
    const { code, email, displayName, password } = this.form.getRawValue();
    const market = this.later() ? null : this.choice();
    this.pending.set(true);
    this.error.set(null);
    this.auth.setup({ code, email, displayName, password, marketplaceUrl: market?.url ?? '', marketplaceKeys: market?.keys ?? {} }).subscribe({
      next: async () => {
        await firstValueFrom(this.auth.refresh());
        await this.session.load();
        await this.router.navigate(['/']);
      },
      error: (e: unknown) => {
        this.error.set(apiError(e, this.i18n));
        this.pending.set(false);
      },
    });
  }
}
