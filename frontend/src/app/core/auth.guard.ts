import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map, of, switchMap } from 'rxjs';
import { AuthService } from './auth.service';

/**
 * Guard d'ERGONOMIE uniquement : il évite d'afficher un écran inutilisable.
 * Il ne protège rien — chaque endpoint est protégé côté Symfony (access_control + Voters).
 */
export const authGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  if (auth.isAuthenticated()) {
    return true;
  }
  return auth.refresh().pipe(
    switchMap((user) => (user ? of(true) : auth.setupPending().pipe(map((pending) => router.createUrlTree([pending ? '/setup' : '/login']))))),
  );
};

/** /login ↔ /setup : tant qu'aucun compte n'existe, seul le formulaire d'installation a un sens (et inversement). */
export const setupGuard = (expected: boolean): CanActivateFn => () => {
  const router = inject(Router);
  return inject(AuthService)
    .setupPending()
    .pipe(map((pending) => (pending === expected ? true : router.createUrlTree([pending ? '/setup' : '/login']))));
};
