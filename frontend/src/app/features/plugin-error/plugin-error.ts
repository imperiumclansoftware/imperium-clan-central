import { TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { UiAlert } from 'ic-angular-uikit';

/** Affiché à la place d'un plugin dont le code n'a pas pu être chargé. */
@Component({
  selector: 'app-plugin-error',
  imports: [TranslatePipe, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-alert tone="danger" [title]="'Module indisponible' | t">
      {{ 'Le module « {name} » n’a pas pu être chargé. Réessayez plus tard ou prévenez un administrateur.' | t: { name: plugin() } }}
    </ui-alert>
  `,
})
export class PluginError {
  /** Lu depuis data.plugin de la route (withComponentInputBinding). */
  readonly plugin = input('');
}
