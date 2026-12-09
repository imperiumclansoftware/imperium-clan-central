import { TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiCard, UiCardHeader, UiIcon } from 'ic-angular-uikit';
import { visibleAdminSections } from './admin-sections';

@Component({
  selector: 'app-admin-home',
  imports: [TranslatePipe, RouterLink, UiCard, UiCardHeader, UiIcon],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <h1>{{ 'Administration' | t }}</h1>
    <div class="grid">
      @for (section of sections(); track section.link.join('/')) {
        <a class="tile" [routerLink]="section.link">
          <ui-card appearance="outlined" interactive>
            <span uiCardHeader class="head"><ui-icon [name]="section.icon" /> {{ section.label | t }}</span>
            <p>{{ section.description | t }}</p>
          </ui-card>
        </a>
      }
    </div>
  `,
  styles: `
    .grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(16rem, 100%), 1fr)); }
    .tile { color: inherit; text-decoration: none; }
    .head { display: flex; align-items: center; gap: 0.5rem; font-weight: var(--ui-font-weight-bold); }
    p { margin: 0; color: var(--ui-color-text-muted); }
  `,
})
export class AdminHome {
  protected readonly sections = visibleAdminSections();
}
