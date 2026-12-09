import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { DOCUMENT, inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { withAppBase } from './app-base';

/** Préfixe des appels API. Angular et l'API sont servis sur le même site (proxy en dev, reverse proxy en prod). */
export const API_PREFIX = '/api/';

/**
 * - n'envoie les credentials (cookie de session) qu'à l'API, jamais à un domaine tiers ;
 * - redirige vers la connexion sur 401 (session expirée) ;
 * - préfixe l'URL par le chemin de base (<base href>) quand l'application est servie sous un sous-chemin.
 * Aucun jeton n'est lu ni stocké côté client : l'authentification repose sur le cookie HttpOnly.
 */
export const apiInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith(API_PREFIX)) {
    return next(req);
  }

  const router = inject(Router);

  const url = withAppBase(req.url, inject(DOCUMENT));

  return next(req.clone({ url, withCredentials: true })).pipe(
    catchError((error: unknown) => {
      if (error instanceof HttpErrorResponse && error.status === 401 && !req.url.startsWith(`${API_PREFIX}me`)) {
        void router.navigate(['/login']);
      }
      return throwError(() => error);
    }),
  );
};
