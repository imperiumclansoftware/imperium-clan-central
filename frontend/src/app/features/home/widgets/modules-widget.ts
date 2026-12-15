import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiWidgetFront } from 'ic-angular-uikit';
import { TranslatePipe } from 'icc-sdk';
import { AuthService } from '../../../core/auth.service';
import { PERMISSIONS } from '../../../core/permissions';
import { PluginService, pluginLink } from '../../../core/plugin.service';

/** Widget « Modules » : raccourcis vers les pages des plugins de fonctionnalité. */
@Component({
  selector: 'app-modules-widget',
  imports: [UiWidgetFront, UiButton, RouterLink, TranslatePipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ng-template uiWidgetFront>
      @if (modules().length === 0) {
        <p class="muted">
          {{ 'Aucun module avec des pages pour le moment.' | t }}
          @if (auth.can(managePlugins)) { <a routerLink="/admin/plugins">{{ 'Parcourir le market' | t }}</a> }
        </p>
      } @else {
        <ul class="modules">
          @for (plugin of modules(); track plugin.id) {
            <li>
              <a uiButton variant="outline" size="sm" icon="fa:puzzle-piece" [routerLink]="link(plugin.id, plugin.menu[0]?.path)">{{ plugin.name }}</a>
            </li>
          }
        </ul>
      }
    </ng-template>
  `,
  styles: `
    .modules { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: .5rem; }
    .muted { color: var(--ui-color-text-muted); margin: 0; }
  `,
})
export class ModulesWidget {
  protected readonly auth = inject(AuthService);
  private readonly plugins = inject(PluginService);
  protected readonly managePlugins = PERMISSIONS.plugins;
  protected readonly link = pluginLink;
  protected readonly modules = computed(() => this.plugins.plugins().filter((p) => p.type === 'feature' && p.menu.length > 0));
}
