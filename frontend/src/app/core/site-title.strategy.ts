import { Injectable, inject } from '@angular/core';
import { RouterStateSnapshot, TitleStrategy } from '@angular/router';
import { SiteService } from './site.service';

/** Titre d'onglet « Page — Nom du site » (nom configurable dans l'administration). */
@Injectable()
export class SiteTitleStrategy extends TitleStrategy {
  private readonly site = inject(SiteService);

  override updateTitle(snapshot: RouterStateSnapshot): void {
    this.site.setPageTitle(this.buildTitle(snapshot));
  }
}
