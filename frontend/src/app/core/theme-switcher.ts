import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { TranslatePipe } from 'icc-sdk';
import { AdminApiService } from './admin-api.service';
import { AuthService } from './auth.service';
import { SiteService } from './site.service';

/** Pictogrammes des thèmes de l'uikit (mêmes tracés que le sélecteur de la démo de l'uikit). */
const ICONS: Readonly<Record<string, string>> = {
  light: 'M12 3v2M12 19v2M5.6 5.6l1.4 1.4M17 17l1.4 1.4M3 12h2M19 12h2M5.6 18.4 7 17M17 7l1.4-1.4M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z',
  dark: 'M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z',
  system: 'M3 5h18v11H3zM8 20h8M12 16v4',
  'season-light':
    'M7 20h10M10 20c5.5-2.5.8-6.4 3-10M9.5 9.4c1.1.8 1.8 2.2 2.3 3.7-2 .4-3.5.4-4.8-.3-1.2-.6-2.3-1.9-3-4.2 2.8-.5 4.4 0 5.5.8zM14.1 6a7 7 0 0 0-1.1 4c1.9-.1 3.3-.6 4.3-1.4 1-1 1.6-2.3 1.7-4.6-2.7.1-4 1-4.9 2z',
  'season-dark': 'M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10ZM2 21c0-3 1.85-5.36 5.08-6',
  'imperium-dark': 'M2 18h20M4 18 2.5 7l5.5 4.5L12 4l4 7.5L21.5 7 20 18',
};
/** Palette : thème sans pictogramme dédié. */
const FALLBACK_ICON = 'M12 3a9 9 0 1 0 0 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.5 1.5-1.5H16a5 5 0 0 0 5-5c0-4.4-4-8-9-8ZM7.5 12h.01M10 8h.01M14 8h.01M16.5 12h.01';

/**
 * Choix du thème dans la barre du haut, à la manière de la démo de l'uikit : un bouton-icône par thème proposé par le
 * site (Administration › Site). Le choix est enregistré dans le compte et appliqué tout de suite (SiteService).
 */
@Component({
  selector: 'app-theme-switcher',
  imports: [TranslatePipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (themes().length > 1) {
      <div class="theme-switch" role="radiogroup" [attr.aria-label]="'Thème' | t">
        @for (theme of themes(); track theme.name) {
          <button type="button" role="radio" [attr.aria-checked]="active() === theme.name" [attr.aria-label]="theme.label"
                  [title]="theme.label" [disabled]="busy()" (click)="choose(theme.name)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path [attr.d]="icon(theme.name)" />
            </svg>
          </button>
        }
      </div>
    }
  `,
  styles: `
    :host { display: contents; }
    .theme-switch { display: flex; flex: none; gap: 2px; padding: 3px; margin-inline-end: var(--ui-space-2, .5rem); border-radius: var(--ui-radius-full); background: var(--ui-color-neutral-subtle); }
    .theme-switch button { display: grid; place-items: center; width: 2rem; height: 2rem; border: 0; border-radius: var(--ui-radius-full); background: transparent; color: var(--ui-color-text-muted); cursor: pointer; }
    .theme-switch button:hover { color: var(--ui-color-text); }
    .theme-switch button[aria-checked='true'] { background: var(--ui-color-surface); color: var(--ui-color-primary-text); box-shadow: var(--ui-shadow-sm); }
    .theme-switch button:focus-visible { outline: 2px solid var(--ui-color-focus-ring); }
    .theme-switch button:disabled { cursor: progress; }
    .theme-switch svg { width: 1.05rem; height: 1.05rem; }
    /* Écrans étroits : le choix reste disponible dans « Mon compte ». */
    @media (max-width: 40rem) { .theme-switch { display: none; } }
  `,
})
export class ThemeSwitcher {
  private readonly site = inject(SiteService);
  private readonly auth = inject(AuthService);
  private readonly api = inject(AdminApiService);
  protected readonly busy = signal(false);

  protected readonly themes = computed(() => this.site.site().themes);
  /** Thème appliqué : celui du compte s'il est encore proposé, sinon celui du site. */
  protected readonly active = computed(() => {
    const chosen = this.auth.currentUser()?.theme;
    return chosen && this.themes().some((t) => t.name === chosen) ? chosen : this.site.site().defaultTheme;
  });

  protected icon(name: string): string {
    return ICONS[name] ?? FALLBACK_ICON;
  }

  protected choose(name: string): void {
    const user = this.auth.currentUser();
    if (!user || this.busy() || name === this.active()) {
      return;
    }
    const previous = user.theme;
    this.busy.set(true);
    this.auth.patch({ theme: name }); // appliqué tout de suite par SiteService
    // displayName et locale à null : inchangés côté serveur.
    this.api.savePreferences({ theme: name, displayName: null, locale: null }).subscribe({
      next: () => this.busy.set(false),
      error: () => {
        this.auth.patch({ theme: previous });
        this.busy.set(false);
      },
    });
  }
}
