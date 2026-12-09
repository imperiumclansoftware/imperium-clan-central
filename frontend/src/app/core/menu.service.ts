import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { catchError, firstValueFrom, of } from 'rxjs';

export type MenuPosition = 'header' | 'left' | 'right' | 'footer';

export interface MenuLink {
  readonly label: string;
  readonly icon: string | null;
  /** Chemin de l'application ("/admin", "/p/imperium.hello") ou adresse https externe */
  readonly link: string;
  readonly external: boolean;
}

export type Menus = Readonly<Record<MenuPosition, readonly MenuLink[]>>;

const EMPTY: Menus = { header: [], left: [], right: [], footer: [] };

/** Menus de l'utilisateur connecté, filtrés par le serveur (droits, plugins actifs). */
@Injectable({ providedIn: 'root' })
export class MenuService {
  private readonly http = inject(HttpClient);
  private readonly state = signal<Menus>(EMPTY);

  readonly menus = this.state.asReadonly();

  async load(): Promise<void> {
    this.state.set(await firstValueFrom(this.http.get<Menus>('/api/menus').pipe(catchError(() => of(EMPTY)))));
  }

  clear(): void {
    this.state.set(EMPTY);
  }
}
