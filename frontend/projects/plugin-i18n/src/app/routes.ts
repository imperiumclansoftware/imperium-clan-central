import { Routes } from '@angular/router';
import { provideI18nDomain } from 'icc-sdk';
import { DOMAIN } from './api';

/** Routes exposées à Imperium Clan Central (relatives à /admin/p/imperium.i18n), chemins = frontend.menu du manifeste. */
export const routes: Routes = [
  {
    path: '',
    providers: [provideI18nDomain(DOMAIN)],
    children: [
      { path: '', title: 'Traductions', loadComponent: () => import('./strings-page').then((m) => m.StringsPage) },
      { path: 'langues', title: 'Langues et formats', loadComponent: () => import('./locales-page').then((m) => m.LocalesPage) },
      { path: 'market', title: 'Traductions sur le market', loadComponent: () => import('./market-page').then((m) => m.MarketPage) },
    ],
  },
];
