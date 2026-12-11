import { I18n, TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, effect, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable } from 'rxjs';
import { UiAlert, UiButton, UiCheckbox, UiTextField } from 'ic-angular-uikit';
import { apiError } from '../../core/admin-api.service';

/** Résultat du test de connexion à un market (rien n'est encore enregistré). */
export interface MarketProbe {
  readonly url: string;
  readonly keys: Readonly<Record<string, string>>;
  readonly plugins: number;
}

/** Market choisi : adresse testée et clés de signature approuvées par l'administrateur. */
export interface MarketChoice {
  readonly url: string;
  readonly keys: Readonly<Record<string, string>>;
}

/**
 * Choix du market (installation, Administration → Plugins) : adresse, test de connexion côté serveur, puis
 * approbation explicite de la clé de signature affichée. Émet null tant que le test n'a pas réussi.
 */
@Component({
  selector: 'app-marketplace-picker',
  imports: [TranslatePipe, FormsModule, UiTextField, UiButton, UiAlert, UiCheckbox],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="picker">
      @if (locked()) {
        <p class="picker__locked">{{ 'Market imposé par la configuration du serveur : {url}' | t: { url: url() } }}</p>
      } @else {
        <ui-text-field [label]="'Adresse du market' | t" type="url" name="marketplaceUrl" placeholder="https://market.example.org"
                       autocomplete="url" [maxLength]="255" [ngModel]="address()" (ngModelChange)="edit($event)"
                       [hint]="'Adresse publique du market d’où installer les plugins.' | t" />
      }
      <div class="picker__actions">
        <button uiButton type="button" variant="outline" icon="lucide:plug" [loading]="testing()"
                [disabled]="testing() || (!locked() && !address().trim()) || !!blocked()" (click)="test()">{{ 'Tester la connexion' | t }}</button>
        @if (blocked(); as reason) {
          <small class="muted">{{ reason }}</small>
        }
      </div>
      @if (error(); as message) {
        <ui-alert tone="danger">{{ message }}</ui-alert>
      }
      @if (probe(); as result) {
        <ui-alert tone="success" [title]="'Market joint' | t">
          {{ result.plugins === 1 ? ('1 plugin disponible.' | t) : ('{count} plugins disponibles.' | t: { count: result.plugins }) }}
        </ui-alert>
        @for (key of keyList(result); track key.id) {
          <div class="picker__key">
            <span>{{ 'Clé de signature « {id} »' | t: { id: key.id } }}</span>
            <code>{{ key.value }}</code>
          </div>
        }
        <ui-checkbox [checked]="approve()" (changed)="setApprove($event)"
                     [description]="'Comparez-la à celle affichée dans les journaux du market (ICC_PLUGIN_TRUSTED_KEYS) : seuls les plugins signés par une clé approuvée s’installent.' | t">
          {{ 'J’approuve cette clé de signature' | t }}
        </ui-checkbox>
      }
    </div>
  `,
  styles: `
    .picker { display: grid; gap: 0.75rem; }
    .picker__locked { margin: 0; }
    .picker__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; }
    .picker__key { display: grid; gap: 0.25rem; font-size: 0.9rem; }
    .picker__key code { overflow-wrap: anywhere; padding: 0.4rem 0.6rem; border-radius: 0.4rem; background: var(--ui-color-surface-2, rgba(255, 255, 255, 0.06)); }
    .muted { color: var(--ui-color-text-muted, inherit); }
  `,
})
export class MarketplacePicker {
  private readonly i18n = inject(I18n);

  /** Adresse imposée par ICC_MARKETPLACE_URL : seules les clés sont à approuver. */
  readonly locked = input(false);
  /** Adresse actuelle (ou imposée). */
  readonly url = input('');
  /** Test de connexion (l'installation y ajoute le code d'installation). */
  readonly tester = input.required<(url: string) => Observable<MarketProbe>>();
  /** Raison pour laquelle le test n'est pas encore possible (ex. code d'installation à saisir). */
  readonly blocked = input<string | null>(null);
  readonly choice = output<MarketChoice | null>();

  protected readonly address = signal('');
  protected readonly probe = signal<MarketProbe | null>(null);
  protected readonly approve = signal(true);
  protected readonly testing = signal(false);
  protected readonly error = signal<string | null>(null);

  constructor() {
    effect(() => this.address.set(this.url()));
  }

  protected edit(value: string): void {
    this.address.set(value);
    this.reset();
  }

  protected test(): void {
    this.reset();
    this.testing.set(true);
    this.tester()(this.address()).subscribe({
      next: (probe) => {
        this.testing.set(false);
        this.probe.set(probe);
        if (!this.locked()) {
          this.address.set(probe.url);
        }
        this.emit();
      },
      error: (e: unknown) => {
        this.testing.set(false);
        this.error.set(apiError(e, this.i18n));
      },
    });
  }

  protected setApprove(value: boolean): void {
    this.approve.set(value);
    this.emit();
  }

  protected keyList(probe: MarketProbe): { id: string; value: string }[] {
    return Object.entries(probe.keys).map(([id, value]) => ({ id, value }));
  }

  private reset(): void {
    this.probe.set(null);
    this.error.set(null);
    this.approve.set(true);
    this.choice.emit(null);
  }

  private emit(): void {
    const probe = this.probe();
    this.choice.emit(probe ? { url: probe.url, keys: this.approve() ? probe.keys : {} } : null);
  }
}
