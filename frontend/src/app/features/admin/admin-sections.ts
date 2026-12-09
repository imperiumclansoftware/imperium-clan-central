import { I18n, i18nKey } from 'icc-sdk';
import { computed, inject } from '@angular/core';
import { AuthService } from '../../core/auth.service';
import { PERMISSIONS } from '../../core/permissions';
import { PluginService, adminPluginLink } from '../../core/plugin.service';

export interface AdminSection {
  /** Lien Angular : ['/admin', 'settings'] ou ['/admin/p', 'imperium.logs'] */
  readonly link: readonly string[];
  /** Lien actif seulement sur ce chemin exact (page racine d'un plugin qui a d'autres pages). */
  readonly exact?: boolean;
  readonly label: string;
  readonly icon: string;
  readonly description: string;
  readonly permission: string;
}

/** Rubriques de l'administration, affichées selon les droits de l'utilisateur. */
export const ADMIN_SECTIONS: readonly AdminSection[] = [
  { link: ['/admin', 'settings'], label: i18nKey('Configuration du site'), icon: 'lucide:sliders-horizontal', description: i18nKey('Nom du site, thème par défaut, thèmes proposés.'), permission: PERMISSIONS.settings },
  { link: ['/admin', 'users'], label: i18nKey('Utilisateurs'), icon: 'lucide:users', description: i18nKey('Comptes, rôles, activation.'), permission: PERMISSIONS.users },
  { link: ['/admin', 'roles'], label: i18nKey('Rôles et droits'), icon: 'lucide:shield-check', description: i18nKey('Rôles et droits du cœur et des plugins.'), permission: PERMISSIONS.roles },
  { link: ['/admin', 'menus'], label: i18nKey('Menus'), icon: 'lucide:panels-top-left', description: i18nKey('Entrées et position : haut, gauche, droite, pied de page.'), permission: PERMISSIONS.menus },
  { link: ['/admin', 'smtp'], label: i18nKey('Envoi d’e-mails'), icon: 'lucide:mail', description: i18nKey('Serveur SMTP et adresse d’expédition.'), permission: PERMISSIONS.smtp },
  { link: ['/admin', 'plugins'], label: i18nKey('Plugins'), icon: 'lucide:blocks', description: i18nKey('Market, plugins installés, historique.'), permission: PERMISSIONS.plugins },
];

/** Rubriques visibles par l'utilisateur : celles du cœur puis les pages des plugins d'administration. */
export function visibleAdminSections() {
  const auth = inject(AuthService);
  const plugins = inject(PluginService);
  const i18n = inject(I18n);
  return computed<AdminSection[]>(() => [
    ...ADMIN_SECTIONS.filter((s) => auth.can(s.permission)),
    ...plugins.adminPlugins().flatMap((plugin) =>
      plugin.menu
        .filter((page) => page.permission !== null && auth.can(page.permission))
        .map((page) => ({
          link: adminPluginLink(plugin.id, page.path),
          exact: page.path === '' && plugin.menu.length > 1,
          label: page.label,
          icon: `lucide:${page.icon ?? 'puzzle'}`,
          description: i18n.t('Plugin {name}', { name: plugin.name }),
          permission: page.permission ?? '',
        })),
    ),
  ]);
}
