import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from './auth.service';
import { ADMIN_PERMISSIONS } from './permissions';
import { PluginService } from './plugin.service';

/**
 * Ergonomie uniquement : évite d'afficher une page d'administration inutilisable.
 * L'API refuse de toute façon (403) sans le droit.
 */
export function permissionGuard(...anyOf: string[]): CanActivateFn {
  return () => inject(AuthService).canAny(anyOf) || inject(Router).createUrlTree(['/']);
}

/** Accès à l'Administration : un droit d'administration du cœur ou d'une page de plugin d'administration. */
export const adminAreaGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const extra = inject(PluginService).adminPermissions();
  return auth.canAny([...ADMIN_PERMISSIONS, ...extra]) || inject(Router).createUrlTree(['/']);
};

export { ADMIN_PERMISSIONS, DOCS_PERMISSION, PERMISSIONS } from './permissions';
