import { TranslatePipe } from 'icc-sdk';
import { NgTemplateOutlet } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import {
  UiAppBar, UiAppBarEnd, UiAppBarStart, UiButton, UiLayout, UiLayoutFooter, UiMenu, UiMenuItem, UiSidebar,
  UiSidebarToggle, UiSubmenu,
} from 'ic-angular-uikit';
import { AuthService } from './core/auth.service';
import { LanguageSwitcher } from './core/language-switcher';
import { ThemeSwitcher } from './core/theme-switcher';
import { MenuService } from './core/menu.service';
import { ADMIN_PERMISSIONS, DOCS_PERMISSION } from './core/permissions';
import { PluginService } from './core/plugin.service';
import { sessionLoader } from './core/session';
import { SiteService } from './core/site.service';
import { appIcon } from './core/icons';

@Component({
  selector: 'app-root',
  imports: [TranslatePipe, LanguageSwitcher, ThemeSwitcher,
    NgTemplateOutlet, RouterOutlet, RouterLink, RouterLinkActive,
    UiLayout, UiLayoutFooter, UiAppBar, UiAppBarStart, UiAppBarEnd, UiSidebar, UiSidebarToggle, UiMenu, UiMenuItem, UiSubmenu, UiButton,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ng-template #links let-items>
      @for (item of items; track item.link) {
        @if (item.external) {
          <a uiMenuItem [icon]="icon(item.icon)" [href]="item.link" target="_blank" rel="noopener noreferrer">{{ item.label }}</a>
        } @else {
          <a uiMenuItem [icon]="icon(item.icon)" [routerLink]="item.link" routerLinkActive #rla="routerLinkActive"
             [routerLinkActiveOptions]="{ exact: item.link === '/' }" [active]="rla.isActive">{{ item.label }}</a>
        }
      }
    </ng-template>

    @if (auth.isAuthenticated()) {
      <ui-layout [contentLabel]="'Contenu' | t">
        <ui-app-bar>
          <div uiAppBarStart class="brand">
            @if (menus.menus().left.length > 0) {
              <button uiButton variant="ghost" iconOnly icon="fa:bars" [attr.aria-label]="'Menu secondaire' | t" [uiSidebarToggle]="left"></button>
            }
            <a routerLink="/" class="brand__name">{{ site.site().siteName }}</a>
          </div>
          @if (menus.menus().header.length > 0) {
            <ui-menu orientation="horizontal" [ariaLabel]="'Menu principal' | t">
              <ng-container *ngTemplateOutlet="links; context: { $implicit: menus.menus().header }" />
            </ui-menu>
          }
          <div uiAppBarEnd class="user">
            <app-theme-switcher />
            <app-language-switcher />
            <ui-menu orientation="horizontal" [ariaLabel]="'Mon compte' | t" [landmark]="false">
              <ui-submenu [label]="auth.currentUser()?.displayName ?? ''" icon="fa:user">
                <a uiMenuItem icon="fa:user" routerLink="/account">{{ 'Mon compte' | t }}</a>
                @if (canAdmin()) {
                  <a uiMenuItem icon="fa:gear" routerLink="/admin">{{ 'Administration' | t }}</a>
                }
                @if (auth.can(docsPermission)) {
                  <a uiMenuItem icon="fa:book-open" routerLink="/docs">{{ 'Documentation technique' | t }}</a>
                }
                <button uiMenuItem icon="fa:right-from-bracket" (click)="logout()">{{ 'Se déconnecter' | t }}</button>
              </ui-submenu>
            </ui-menu>
          </div>
        </ui-app-bar>

        <ui-sidebar #left position="left" collapseTo="rail" [ariaLabel]="'Menu secondaire' | t" [hidden]="menus.menus().left.length === 0">
          <ui-menu [ariaLabel]="'Menu secondaire' | t">
            <ng-container *ngTemplateOutlet="links; context: { $implicit: menus.menus().left }" />
          </ui-menu>
        </ui-sidebar>

        @if (menus.menus().right.length > 0) {
          <ui-sidebar position="right" collapseTo="closed" [ariaLabel]="'Menu alternatif' | t">
            <ui-menu [ariaLabel]="'Menu alternatif' | t">
              <ng-container *ngTemplateOutlet="links; context: { $implicit: menus.menus().right }" />
            </ui-menu>
          </ui-sidebar>
        }

        <router-outlet />

        @if (menus.menus().footer.length > 0) {
          <footer uiLayoutFooter class="footer">
            <ui-menu orientation="horizontal" [ariaLabel]="'Pied de page' | t">
              <ng-container *ngTemplateOutlet="links; context: { $implicit: menus.menus().footer }" />
            </ui-menu>
            <span class="footer__name">{{ site.site().siteName }}</span>
          </footer>
        }
      </ui-layout>
    } @else {
      <main class="public">
        <div class="public__lang"><app-language-switcher mode="select" /></div>
        <router-outlet />
      </main>
    }
  `,
  styles: `
    .brand { display: flex; align-items: center; gap: 0.5rem; }
    .brand__name { color: inherit; text-decoration: none; font-family: var(--ui-font-display, inherit); font-size: 1.25rem; white-space: nowrap; }
    .user { display: flex; align-items: center; }
    .footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
    .footer__name { color: var(--ui-color-text-muted); font-size: 0.875rem; }
    /* Colonne de largeur définie : sinon la largeur en % de la carte de connexion devient circulaire (≈ 0). */
    .public { position: relative; box-sizing: border-box; min-height: 100dvh; display: grid; grid-template-columns: minmax(0, 1fr); place-items: center; padding: 1rem; }
    /* router-outlet est un simple repère : il ne doit pas occuper une ligne de la grille. */
    .public > router-outlet { display: none; }
    .public__lang { position: absolute; inset-block-start: 1rem; inset-inline-end: 1rem; }
  `,
})
export class App {
  protected readonly auth = inject(AuthService);
  protected readonly site = inject(SiteService);
  protected readonly menus = inject(MenuService);
  private readonly session = sessionLoader();
  private readonly router = inject(Router);
  private readonly plugins = inject(PluginService);
  protected readonly docsPermission = DOCS_PERMISSION;

  /** Raccourci du menu utilisateur : un droit d'administration du cœur ou d'une page de plugin d'administration. */
  protected readonly canAdmin = computed(() => this.auth.canAny([...ADMIN_PERMISSIONS, ...this.plugins.adminPermissions()]));

  /** Icône d'une entrée de menu (nom Font Awesome validé côté serveur ; anciens noms Lucide acceptés). */
  protected icon(name: string | null): string {
    return appIcon(name);
  }

  protected logout(): void {
    this.auth.logout().subscribe(() => {
      this.session.clear();
      void this.router.navigate(['/login']);
    });
  }
}
