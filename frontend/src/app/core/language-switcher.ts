import { ChangeDetectionStrategy, Component, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { UiMenu, UiMenuItem, UiSelect, UiSelectOption, UiSubmenu } from 'ic-angular-uikit';
import { I18n, TranslatePipe } from 'icc-sdk';
import { AdminApiService } from './admin-api.service';
import { AuthService } from './auth.service';

/**
 * Choix de la langue, visible seulement si le site en propose plusieurs.
 * - `menu` : sous-menu de la barre du haut (utilisateurs connectés) ;
 * - `select` : liste compacte (page de connexion, visiteurs).
 * Le choix est mémorisé dans le navigateur (cookie) et, pour un utilisateur connecté, dans son compte ;
 * la page est rechargée : textes, dates et montants de toute l'application changent.
 */
@Component({
  selector: 'app-language-switcher',
  imports: [FormsModule, TranslatePipe, UiMenu, UiMenuItem, UiSubmenu, UiSelect],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (i18n.locales().length > 1) {
      @if (mode() === 'menu') {
        <ui-menu orientation="horizontal" [ariaLabel]="'Langue' | t" [landmark]="false">
          <ui-submenu [label]="current()" icon="lucide:languages">
            @for (l of i18n.locales(); track l.code) {
              <button uiMenuItem [icon]="l.code === i18n.locale() ? 'lucide:check' : undefined" [active]="l.code === i18n.locale()"
                      [attr.aria-current]="l.code === i18n.locale() ? 'true' : null" [attr.lang]="l.code" [disabled]="busy()"
                      (click)="choose(l.code)">{{ l.label }}</button>
            }
          </ui-submenu>
        </ui-menu>
      } @else {
        <ui-select class="select" size="sm" icon="lucide:languages" [ariaLabel]="'Langue' | t" [options]="options()"
                   [ngModel]="i18n.locale()" (ngModelChange)="choose($event)" [disabled]="busy()" />
      }
    }
  `,
  styles: `
    :host { display: contents; }
    .select { display: block; min-inline-size: 10rem; }
  `,
})
export class LanguageSwitcher {
  readonly mode = input<'menu' | 'select'>('menu');

  protected readonly i18n = inject(I18n);
  private readonly auth = inject(AuthService);
  private readonly api = inject(AdminApiService);
  protected readonly busy = signal(false);

  protected readonly current = computed(() => this.i18n.locales().find((l) => l.code === this.i18n.locale())?.label ?? this.i18n.locale());
  protected readonly options = computed<UiSelectOption<string>[]>(() => this.i18n.locales().map((l) => ({ value: l.code, label: l.label })));

  protected choose(code: string): void {
    if (code === this.i18n.locale() || this.busy()) {
      return;
    }
    this.busy.set(true);
    this.i18n.rememberLocale(code);
    const user = this.auth.currentUser();
    if (!user) {
      location.reload();
      return;
    }
    // Thème renvoyé tel quel : null signifierait « thème du site ».
    this.api.savePreferences({ theme: user.theme, displayName: null, locale: code }).subscribe({
      next: () => location.reload(),
      error: () => location.reload(), // le cookie suffit pour ce navigateur
    });
  }
}
