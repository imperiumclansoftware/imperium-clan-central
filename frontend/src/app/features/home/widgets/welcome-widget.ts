import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { UiWidgetFront } from 'ic-angular-uikit';
import { I18n, TranslatePipe } from 'icc-sdk';
import { AuthService } from '../../../core/auth.service';
import { SiteService } from '../../../core/site.service';

/** Widget « Bienvenue » : nom du site, salutation du membre, date du jour. */
@Component({
  selector: 'app-welcome-widget',
  imports: [UiWidgetFront, TranslatePipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ng-template uiWidgetFront>
      <div class="welcome">
        <p class="eyebrow">{{ 'Quartier général' | t }}</p>
        <p class="name">{{ site.site().siteName }}</p>
        <p class="hello">{{ 'Bonjour {name}, nous sommes le {date}.' | t: { name: auth.currentUser()?.displayName ?? '', date: i18n.date(today, 'date') } }}</p>
      </div>
    </ng-template>
  `,
  styles: `
    .welcome { display: grid; align-content: center; gap: .25rem; block-size: 100%; }
    .eyebrow { margin: 0; text-transform: uppercase; letter-spacing: .15em; font-size: .75rem; color: var(--ui-color-text-muted); }
    .name { margin: 0; font-family: var(--ui-font-display, inherit); font-size: clamp(1.4rem, 3vw, 2.2rem); }
    .hello { margin: 0; color: var(--ui-color-text-muted); }
  `,
})
export class WelcomeWidget {
  protected readonly site = inject(SiteService);
  protected readonly auth = inject(AuthService);
  protected readonly i18n = inject(I18n);
  protected readonly today = new Date();
}
