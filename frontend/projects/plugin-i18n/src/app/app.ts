import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterOutlet } from '@angular/router';

/** Coquille utilisée seulement pour lancer le plugin seul en développement (ng serve plugin-i18n). */
@Component({
  selector: 'i18n-root',
  imports: [RouterOutlet],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `<router-outlet />`,
})
export class App {}
