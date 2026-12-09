import { TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiCard, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { sessionLoader } from '../../core/session';
import { SiteService } from '../../core/site.service';

@Component({
  selector: 'app-login',
  imports: [TranslatePipe, ReactiveFormsModule, UiCard, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-card class="login">
      <h1 class="login__title">{{ site.site().siteName }}</h1>
      <form [formGroup]="form" (ngSubmit)="submit()" class="login__form">
        <ui-text-field [label]="'E-mail' | t" type="email" formControlName="email" autocomplete="username" required />
        <ui-text-field [label]="'Mot de passe' | t" type="password" formControlName="password" autocomplete="current-password" required />
        @if (error()) {
          <!-- Message générique : ne révèle pas si le compte existe -->
          <ui-alert tone="danger">{{ 'Identifiants invalides.' | t }}</ui-alert>
        }
        <button uiButton type="submit" block [loading]="pending()" [disabled]="form.invalid || pending()">{{ 'Se connecter' | t }}</button>
      </form>
    </ui-card>
  `,
  styles: `
    /* ui-card est un conteneur inline-size (sans largeur intrinsèque) : la largeur est portée par l'hôte. */
    :host { display: block; width: min(26rem, 100%); }
    .login__title { margin: 0 0 1.5rem; text-align: center; font-family: var(--ui-font-display, inherit); }
    .login__form { display: grid; gap: 1rem; }
  `,
})
export class Login {
  private readonly auth = inject(AuthService);
  protected readonly site = inject(SiteService);
  private readonly session = sessionLoader();
  private readonly router = inject(Router);

  protected readonly error = signal(false);
  protected readonly pending = signal(false);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });

  protected submit(): void {
    const { email, password } = this.form.getRawValue();
    this.pending.set(true);
    this.error.set(false);
    this.auth.login(email, password).subscribe({
      next: async () => {
        await this.session.load();
        await this.router.navigate(['/']);
      },
      error: () => {
        this.error.set(true);
        this.pending.set(false);
        this.form.controls.password.reset();
      },
    });
  }
}
