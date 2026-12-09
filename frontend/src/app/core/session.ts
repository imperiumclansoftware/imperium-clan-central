import { inject } from '@angular/core';
import { I18n } from 'icc-sdk';
import { MenuService } from './menu.service';
import { PluginService } from './plugin.service';

/** Ce qui dépend de l'utilisateur connecté : routes des plugins et menus. */
export function sessionLoader(): { load: () => Promise<void>; clear: () => void } {
  const plugins = inject(PluginService);
  const menus = inject(MenuService);
  const i18n = inject(I18n);
  return {
    load: async () => {
      // Après connexion : langue choisie par l'utilisateur, routes des plugins et menus (libellés traduits).
      await Promise.all([plugins.load(), menus.load(), i18n.load()]);
    },
    clear: () => {
      plugins.clear();
      menus.clear();
    },
  };
}
