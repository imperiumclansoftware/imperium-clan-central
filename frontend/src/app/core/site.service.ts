import { HttpClient } from '@angular/common/http';
import { Injectable, effect, inject, signal } from '@angular/core';
import { Title } from '@angular/platform-browser';
import { ThemeService } from 'ic-angular-uikit';
import { catchError, firstValueFrom, of } from 'rxjs';
import { AuthService } from './auth.service';

export interface ThemeOption {
  readonly name: string;
  readonly label: string;
}

export interface SiteInfo {
  readonly siteName: string;
  readonly defaultTheme: string;
  readonly themes: readonly ThemeOption[];
}

const FALLBACK: SiteInfo = { siteName: 'Imperium Clan Central', defaultTheme: 'imperium-dark', themes: [] };

/**
 * Nom du site et thèmes (GET /api/site, public). Applique le thème : celui choisi par l'utilisateur
 * s'il est encore proposé, sinon le thème par défaut du site.
 */
@Injectable({ providedIn: 'root' })
export class SiteService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly theme = inject(ThemeService);
  private readonly title = inject(Title);
  private readonly info = signal<SiteInfo>(FALLBACK);
  private readonly page = signal<string | undefined>(undefined);

  readonly site = this.info.asReadonly();

  constructor() {
    // Titre recalculé à chaque navigation et à chaque changement du nom du site.
    effect(() => {
      const name = this.info().siteName;
      const page = this.page();
      this.title.setTitle(page ? `${page} — ${name}` : name);
    });
    effect(() => {
      const site = this.info();
      const chosen = this.auth.currentUser()?.theme;
      const available = site.themes.some((t) => t.name === chosen);
      this.theme.setTheme(chosen && available ? chosen : site.defaultTheme);
    });
  }

  async load(): Promise<void> {
    this.info.set(await firstValueFrom(this.http.get<SiteInfo>('/api/site').pipe(catchError(() => of(FALLBACK)))));
  }

  /** Titre d'onglet : « Page — Nom du site ». */
  setPageTitle(page: string | undefined): void {
    this.page.set(page);
  }
}
