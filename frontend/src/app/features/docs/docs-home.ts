import { TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { UiBadge, UiCard, UiCardHeader } from 'ic-angular-uikit';
import { DocsApiService, PLUGIN_TYPE_LABELS } from '../../core/docs-api.service';

@Component({
  selector: 'app-docs-home',
  imports: [TranslatePipe, RouterLink, UiCard, UiCardHeader, UiBadge],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <h1>{{ 'Documentation technique' | t }}</h1>
    <p class="muted">
      {{ 'Comment utiliser les API, services, droits, rôles et pages des plugins installés sur cette instance.
      Chaque fiche est générée depuis le plugin (routes et droits réellement exigés) et complétée par la documentation de son éditeur.' | t }}
    </p>
    <div class="grid">
      @for (plugin of plugins.value() ?? []; track plugin.id) {
        <a class="tile" [routerLink]="['/docs', plugin.id]">
          <ui-card appearance="outlined" interactive>
            <span uiCardHeader class="head"><strong>{{ plugin.name }}</strong> <small class="muted">v{{ plugin.version }}</small></span>
            <span class="badges">
              <ui-badge tone="neutral" pill>{{ types[plugin.type] | t }}</ui-badge>
              @if (!plugin.enabled) { <ui-badge tone="warning" pill>{{ 'Désactivé' | t }}</ui-badge> }
              <ui-badge tone="primary" pill>{{ '{count} page(s)' | t: { count: plugin.pages } }}</ui-badge>
            </span>
            <p class="muted">{{ plugin.description }}</p>
          </ui-card>
        </a>
      } @empty {
        <p class="muted">{{ 'Aucun plugin installé.' | t }}</p>
      }
    </div>
  `,
  styles: `
    .grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(18rem, 100%), 1fr)); margin-top: 1rem; }
    .tile { color: inherit; text-decoration: none; }
    .head { display: flex; align-items: baseline; gap: 0.5rem; }
    .badges { display: flex; flex-wrap: wrap; gap: 0.25rem; margin-block: 0.5rem; }
    .muted { color: var(--ui-color-text-muted); }
  `,
})
export class DocsHome {
  protected readonly types = PLUGIN_TYPE_LABELS;
  private readonly api = inject(DocsApiService);
  protected readonly plugins = rxResource({ stream: () => this.api.plugins() });
}
