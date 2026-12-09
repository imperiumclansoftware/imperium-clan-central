import { Routes } from '@angular/router';
import { provideI18nDomain } from 'icc-sdk';
import { DOMAIN } from './api';

/** Routes exposées à Imperium Clan Central (relatives à /p/imperium.celebrities). Textes traduits dans le domaine du plugin. */
export const routes: Routes = [
  {
    path: '',
    providers: [provideI18nDomain(DOMAIN)],
    children: [
      { path: '', title: 'Célébrités', loadComponent: () => import('./people-page').then((m) => m.PeoplePage) },
      { path: ':id', title: 'Célébrité', loadComponent: () => import('./person-page').then((m) => m.PersonPage) },
    ],
  },
];
