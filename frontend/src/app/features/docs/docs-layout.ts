import { TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { UiMenu, UiMenuItem } from 'ic-angular-uikit';
import { DocsApiService } from '../../core/docs-api.service';

/** Espace Documentation technique : sommaire des plugins installés à gauche, contenu à droite. */
@Component({
  selector: 'app-docs-layout',
  imports: [TranslatePipe, RouterOutlet, RouterLink, RouterLinkActive, UiMenu, UiMenuItem],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="docs">
      <nav class="docs__nav" [attr.aria-label]="'Plugins documentés' | t">
        <ui-menu [ariaLabel]="'Documentation' | t" [landmark]="false">
          <a uiMenuItem icon="lucide:book-open" routerLink="/docs" routerLinkActive #home="routerLinkActive"
             [routerLinkActiveOptions]="{ exact: true }" [active]="home.isActive">{{ 'Documentation technique' | t }}</a>
          @for (plugin of plugins.value() ?? []; track plugin.id) {
            <a uiMenuItem icon="lucide:puzzle" [routerLink]="['/docs', plugin.id]" routerLinkActive #rla="routerLinkActive"
               [active]="rla.isActive">{{ plugin.name }}</a>
          }
        </ui-menu>
      </nav>
      <div class="docs__content"><router-outlet /></div>
    </div>
  `,
  styles: `
    .docs { display: grid; gap: 1.5rem; grid-template-columns: minmax(0, 1fr); }
    @media (width >= 64rem) {
      .docs { grid-template-columns: 15rem minmax(0, 1fr); }
      .docs__nav { position: sticky; top: 1rem; align-self: start; }
    }
  `,
})
export class DocsLayout {
  private readonly api = inject(DocsApiService);
  protected readonly plugins = rxResource({ stream: () => this.api.plugins() });
}
