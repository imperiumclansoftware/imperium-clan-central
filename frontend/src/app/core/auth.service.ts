import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, map, of, tap } from 'rxjs';

export interface CurrentUser {
  readonly id: string; // UUID opaque : ni généré ni interprété côté client
  readonly email: string;
  readonly displayName: string;
  readonly roles: readonly string[];
  /** Rôle « tous les droits ». */
  readonly admin: boolean;
  /** Droits effectifs : pour l'ergonomie (masquer un menu), l'API les revérifie toujours. */
  readonly permissions: readonly string[];
  readonly theme: string | null;
  /** Langue choisie ; null = langue par défaut du site (ou du navigateur). */
  readonly locale: string | null;
}

/**
 * État d'authentification en mémoire uniquement (signal).
 * Jamais de jeton ni de donnée personnelle dans localStorage / sessionStorage.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly user = signal<CurrentUser | null>(null);

  readonly currentUser = this.user.asReadonly();
  readonly isAuthenticated = computed(() => this.user() !== null);
  readonly isAdmin = computed(() => this.user()?.admin ?? false);

  /** Ergonomie uniquement : chaque API vérifie elle-même le droit. */
  can(permission: string): boolean {
    return this.user()?.permissions.includes(permission) ?? false;
  }

  canAny(permissions: readonly string[]): boolean {
    return permissions.length === 0 || permissions.some((p) => this.can(p));
  }

  /** Recharge la session existante (cookie HttpOnly) au démarrage ou après un rafraîchissement. */
  refresh(): Observable<CurrentUser | null> {
    return this.http.get<{ user: CurrentUser | null }>('/api/session').pipe(
      map((session) => session.user),
      catchError(() => of(null)),
      tap((user) => this.user.set(user)),
    );
  }

  /** Installation : vrai tant qu'aucun compte n'existe (formulaire du premier administrateur). */
  setupPending(): Observable<boolean> {
    return this.http.get<{ pending: boolean }>('/api/setup').pipe(
      map((state) => state.pending),
      catchError(() => of(false)),
    );
  }

  /** Crée le premier administrateur ; la session est ouverte par le serveur, recharger ensuite avec refresh(). */
  setup(input: { code: string; email: string; displayName: string; password: string }): Observable<void> {
    return this.http.post<unknown>('/api/setup', input).pipe(map(() => undefined));
  }

  login(email: string, password: string): Observable<CurrentUser> {
    return this.http.post<CurrentUser>('/api/login', { email, password }).pipe(tap((user) => this.user.set(user)));
  }

  logout(): Observable<void> {
    return this.http.post<null>('/api/logout', null).pipe(
      map(() => undefined),
      tap(() => this.user.set(null)),
    );
  }

  /** Met à jour la copie locale après une modification du compte (préférences). */
  patch(changes: Partial<Pick<CurrentUser, 'displayName' | 'theme'>>): void {
    const user = this.user();
    if (user) {
      this.user.set({ ...user, ...changes });
    }
  }
}
