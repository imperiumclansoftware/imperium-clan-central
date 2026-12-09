import { Routes } from '@angular/router';
import { provideI18nDomain } from 'icc-sdk';

/** Routes exposées à Imperium Clan Central (relatives à /admin/p/imperium.logs). Textes traduits dans le domaine du plugin. */
export const routes: Routes = [
  {
    path: '',
    providers: [provideI18nDomain('imperium.logs')],
    children: [{ path: '', title: 'Journaux', loadComponent: () => import('./logs-page').then((m) => m.LogsPage) }],
  },
];
