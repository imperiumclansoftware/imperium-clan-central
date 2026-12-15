import { I18n, TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { UiAlert, UiButton, UiCard, UiCardHeader, UiCheckbox, UiSelect, UiSelectOption, UiSwitch, UiTextField } from 'ic-angular-uikit';
import { AdminApiService, SmtpSettings, apiError } from '../../../core/admin-api.service';

type Encryption = SmtpSettings['encryption'];

@Component({
  selector: 'app-smtp-settings',
  imports: [TranslatePipe, FormsModule, UiCard, UiCardHeader, UiTextField, UiSelect, UiSwitch, UiCheckbox, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <h1>{{ 'Envoi d’e-mails' | t }}</h1>
    @if (current(); as s) {
      @if (!s.encryptionKeyConfigured) {
        <ui-alert tone="warning" [title]="'Clé de chiffrement absente' | t">
          {{ 'ICC_DATA_KEY n’est pas configurée sur le serveur : le mot de passe SMTP ne peut pas être enregistré.' | t }}
        </ui-alert>
      }
      <form class="form" (ngSubmit)="save()">
        <ui-card appearance="outlined">
          <strong uiCardHeader>{{ 'Serveur SMTP' | t }}</strong>
          <div class="grid">
            <ui-switch name="enabled" [(ngModel)]="enabled" class="span">{{ 'Activer l’envoi d’e-mails' | t }}</ui-switch>
            <ui-text-field [label]="'Serveur' | t" name="host" [(ngModel)]="host" [placeholder]="'smtp.example.org' | t" [maxLength]="255" />
            <ui-text-field [label]="'Port' | t" name="port" type="number" [(ngModel)]="port" />
            <ui-select [label]="'Chiffrement' | t" name="encryption" [options]="encryptions" [(ngModel)]="encryption" class="span" />
            <ui-text-field [label]="'Identifiant' | t" name="username" [(ngModel)]="username" autocomplete="off" [maxLength]="255" />
            <ui-text-field [label]="'Mot de passe' | t" name="password" type="password" [(ngModel)]="password" autocomplete="new-password"
                           [placeholder]="s.hasPassword ? ('Inchangé' | t) : ''" [disabled]="clearPassword()"
                           [hint]="(s.hasPassword ? 'Enregistré (chiffré). Laissez vide pour le conserver.' : 'Chiffré avant d’être enregistré.') | t" />
            @if (s.hasPassword) {
              <ui-checkbox class="span" [checked]="clearPassword()" (changed)="clearPassword.set($event)">{{ 'Effacer le mot de passe enregistré' | t }}</ui-checkbox>
            }
          </div>
        </ui-card>

        <ui-card appearance="outlined">
          <strong uiCardHeader>{{ 'Expéditeur' | t }}</strong>
          <div class="grid">
            <ui-text-field [label]="'Adresse d’expédition' | t" name="fromAddress" type="email" [(ngModel)]="fromAddress" [maxLength]="180" />
            <ui-text-field [label]="'Nom affiché' | t" name="fromName" [(ngModel)]="fromName" [maxLength]="80" />
          </div>
        </ui-card>

        @if (message(); as m) {
          <ui-alert [tone]="m.tone" dismissible (dismissed)="message.set(null)">{{ m.text }}</ui-alert>
        }
        <div><button uiButton type="submit" icon="fa:floppy-disk" [loading]="saving()">{{ 'Enregistrer' | t }}</button></div>
      </form>

      <ui-card appearance="outlined" class="test">
        <strong uiCardHeader>{{ 'Tester l’envoi' | t }}</strong>
        <form class="inline" (ngSubmit)="test()">
          <ui-text-field [label]="'Destinataire' | t" name="to" type="email" [(ngModel)]="testTo" />
          <button uiButton type="submit" variant="outline" icon="fa:paper-plane" [loading]="testing()" [disabled]="!s.enabled || testTo() === ''">
            {{ 'Envoyer un e-mail de test' | t }}
          </button>
        </form>
        <p class="muted">{{ 'Enregistrez d’abord la configuration : le test utilise les réglages enregistrés.' | t }}</p>
      </ui-card>
    }
  `,
  styles: `
    .form { display: grid; gap: 1rem; max-width: 48rem; }
    .grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(16rem, 100%), 1fr)); }
    .span { grid-column: 1 / -1; }
    .test { max-width: 48rem; margin-top: 1.5rem; }
    .inline { display: flex; flex-wrap: wrap; align-items: end; gap: 1rem; }
    .inline ui-text-field { flex: 1 1 16rem; }
    .muted { color: var(--ui-color-text-muted); margin-bottom: 0; }
  `,
})
export class SmtpSettingsPage {
  private readonly i18n = inject(I18n);
  private readonly api = inject(AdminApiService);

  protected readonly encryptions: UiSelectOption<Encryption>[] = [
    { value: 'tls', label: this.i18n.t('STARTTLS (port 587, recommandé)') },
    { value: 'ssl', label: this.i18n.t('TLS implicite (port 465)') },
    { value: 'none', label: this.i18n.t('Aucun (déconseillé)') },
  ];
  protected readonly current = signal<SmtpSettings | null>(null);
  protected readonly enabled = signal(false);
  protected readonly host = signal('');
  protected readonly port = signal(587);
  protected readonly encryption = signal<Encryption>('tls');
  protected readonly username = signal('');
  protected readonly password = signal('');
  protected readonly clearPassword = signal(false);
  protected readonly fromAddress = signal('');
  protected readonly fromName = signal('');
  protected readonly testTo = signal('');
  protected readonly saving = signal(false);
  protected readonly testing = signal(false);
  protected readonly message = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);

  constructor() {
    this.api.smtp().subscribe((s) => this.apply(s));
  }

  protected save(): void {
    this.saving.set(true);
    this.api
      .saveSmtp({
        enabled: this.enabled(),
        host: this.host().trim(),
        port: Number(this.port()),
        encryption: this.encryption(),
        username: this.username(),
        password: this.clearPassword() ? '' : this.password() === '' ? null : this.password(),
        fromAddress: this.fromAddress().trim(),
        fromName: this.fromName(),
      })
      .subscribe({
        next: (s) => {
          this.apply(s);
          this.saving.set(false);
          this.message.set({ tone: 'success', text: this.i18n.t('Configuration enregistrée.') });
        },
        error: (e: unknown) => {
          this.saving.set(false);
          this.message.set({ tone: 'danger', text: apiError(e, this.i18n) });
        },
      });
  }

  protected test(): void {
    this.testing.set(true);
    this.api.testSmtp(this.testTo()).subscribe({
      next: () => {
        this.testing.set(false);
        this.message.set({ tone: 'success', text: this.i18n.t('E-mail de test envoyé à {to}.', { to: this.testTo() }) });
      },
      error: (e: unknown) => {
        this.testing.set(false);
        this.message.set({ tone: 'danger', text: apiError(e, this.i18n) });
      },
    });
  }

  private apply(s: SmtpSettings): void {
    this.current.set(s);
    this.enabled.set(s.enabled);
    this.host.set(s.host);
    this.port.set(s.port);
    this.encryption.set(s.encryption);
    this.username.set(s.username);
    this.password.set('');
    this.clearPassword.set(false);
    this.fromAddress.set(s.fromAddress);
    this.fromName.set(s.fromName);
  }
}
