/**
 * Codes des droits du cœur (vérifiés par l'API ; côté interface, pour l'ergonomie seulement).
 * Fichier sans dépendance : importable partout sans créer de cycle (routes, gardes, services).
 */
/** Droits d'administration du cœur (même liste que App\Access\CorePermissions). */
export const PERMISSIONS = {
  settings: 'core.settings.manage',
  smtp: 'core.smtp.manage',
  users: 'core.users.manage',
  roles: 'core.roles.manage',
  plugins: 'core.plugins.manage',
  menus: 'core.menus.manage',
} as const;

export const ADMIN_PERMISSIONS: readonly string[] = Object.values(PERMISSIONS);

/** Documentation technique des plugins (espace /docs, hors Administration). */
export const DOCS_PERMISSION = 'core.docs.view';
