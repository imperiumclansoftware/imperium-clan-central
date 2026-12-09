import { TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { UiMenu, UiMenuItem } from 'ic-angular-uikit';
import { visibleAdminSections } from './admin-sections';

@Component({
  selector: 'app-admin-layout',
  imports: [TranslatePipe, RouterOutlet, RouterLink, RouterLinkActive, UiMenu, UiMenuItem],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="admin">
      <nav class="admin__nav" [attr.aria-label]="'Rubriques de l’administration' | t">
        <ui-menu [ariaLabel]="'Administration' | t" [landmark]="false">
          <a uiMenuItem icon="lucide:settings" routerLink="/admin" routerLinkActive #home="routerLinkActive"
             [routerLinkActiveOptions]="{ exact: true }" [active]="home.isActive">{{ 'Administration' | t }}</a>
          @for (section of sections(); track section.link.join('/')) {
            <a uiMenuItem [icon]="section.icon" [routerLink]="section.link" routerLinkActive #rla="routerLinkActive"
               [routerLinkActiveOptions]="{ exact: section.exact ?? false }" [active]="rla.isActive">{{ section.label | t }}</a>
          }
        </ui-menu>
      </nav>
      <div class="admin__content"><router-outlet /></div>
    </div>
  `,
  styles: `
    .admin { display: grid; gap: 1.5rem; grid-template-columns: minmax(0, 1fr); }
    @media (width >= 64rem) {
      .admin { grid-template-columns: 15rem minmax(0, 1fr); }
      .admin__nav { position: sticky; top: 1rem; align-self: start; }
    }
  `,
})
export class AdminLayout {
  protected readonly sections = visibleAdminSections();
}
