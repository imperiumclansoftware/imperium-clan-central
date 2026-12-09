import { ChangeDetectionStrategy, Component } from '@angular/core';
import { UiWidgetFront } from 'ic-angular-uikit';
import { TranslatePipe } from 'icc-sdk';

/** Remplaçant d'un widget de plugin dont le code n'a pas pu être chargé. */
@Component({
  selector: 'app-unavailable-widget',
  imports: [UiWidgetFront, TranslatePipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ng-template uiWidgetFront>
      <p class="muted">{{ 'Ce widget n’a pas pu être chargé. Réessayez plus tard ou prévenez un administrateur.' | t }}</p>
    </ng-template>
  `,
  styles: `.muted { color: var(--ui-color-text-muted); margin: 0; }`,
})
export class UnavailableWidget {}
