import { Routes } from '@angular/router';
import { authGuard, setupGuard } from './core/auth.guard';
import { adminAreaGuard, permissionGuard } from './core/permission.guard';
import { DOCS_PERMISSION, PERMISSIONS } from './core/permissions';

/** Routes du cœur. Les routes des plugins (/p/{id}) sont ajoutées par PluginService après connexion. */
export const baseRoutes: Routes = [
  { path: 'setup', title: 'Installation', canActivate: [setupGuard(true)], loadComponent: () => import('./features/setup/setup').then((m) => m.Setup) },
  { path: 'login', title: 'Connexion', canActivate: [setupGuard(false)], loadComponent: () => import('./features/login/login').then((m) => m.Login) },
  { path: '', pathMatch: 'full', title: 'Accueil', canActivate: [authGuard], loadComponent: () => import('./features/home/home').then((m) => m.Home) },
  { path: 'account', title: 'Mon compte', canActivate: [authGuard], loadComponent: () => import('./features/account/account').then((m) => m.Account) },
  {
    path: 'docs',
    canActivate: [authGuard, permissionGuard(DOCS_PERMISSION)],
    loadComponent: () => import('./features/docs/docs-layout').then((m) => m.DocsLayout),
    children: [
      { path: '', pathMatch: 'full', title: 'Documentation technique', loadComponent: () => import('./features/docs/docs-home').then((m) => m.DocsHome) },
      { path: ':pluginId', title: 'Documentation technique', loadComponent: () => import('./features/docs/plugin-doc').then((m) => m.PluginDoc) },
    ],
  },
  {
    path: 'admin',
    canActivate: [authGuard, adminAreaGuard],
    loadComponent: () => import('./features/admin/admin-layout').then((m) => m.AdminLayout),
    children: [
      { path: '', pathMatch: 'full', title: 'Administration', loadComponent: () => import('./features/admin/admin-home').then((m) => m.AdminHome) },
      { path: 'settings', title: 'Configuration du site', canActivate: [permissionGuard(PERMISSIONS.settings)], loadComponent: () => import('./features/admin/settings/site-settings').then((m) => m.SiteSettingsPage) },
      { path: 'smtp', title: 'Envoi d’e-mails', canActivate: [permissionGuard(PERMISSIONS.smtp)], loadComponent: () => import('./features/admin/smtp/smtp-settings').then((m) => m.SmtpSettingsPage) },
      { path: 'users', title: 'Utilisateurs', canActivate: [permissionGuard(PERMISSIONS.users)], loadComponent: () => import('./features/admin/users/users-admin').then((m) => m.UsersAdmin) },
      { path: 'roles', title: 'Rôles et droits', canActivate: [permissionGuard(PERMISSIONS.roles)], loadComponent: () => import('./features/admin/roles/roles-admin').then((m) => m.RolesAdmin) },
      { path: 'menus', title: 'Menus', canActivate: [permissionGuard(PERMISSIONS.menus)], loadComponent: () => import('./features/admin/menus/menus-admin').then((m) => m.MenusAdmin) },
      { path: 'plugins', title: 'Plugins', canActivate: [permissionGuard(PERMISSIONS.plugins)], loadComponent: () => import('./features/admin/plugins-admin').then((m) => m.PluginsAdmin) },
    ],
  },
  { path: '**', redirectTo: '' },
];

/** Insère des routes avant la route joker finale. */
export function withExtraRoutes(base: Routes, extra: Routes): Routes {
  const wildcard = base.filter((r) => r.path === '**');
  return [...base.filter((r) => r.path !== '**'), ...extra, ...wildcard];
}
