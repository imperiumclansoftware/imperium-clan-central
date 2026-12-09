import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map } from 'rxjs';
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
  return auth.refresh().pipe(map((user) => (user ? true : router.createUrlTree(['/login']))));
};
