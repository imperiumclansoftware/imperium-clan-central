import { TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, computed, inject, input, signal } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { UiAlert, UiBadge, UiCard, UiCardHeader, UiRichText, UiTab, UiTabs } from 'ic-angular-uikit';
import { DocsApiService, PLUGIN_TYPE_LABELS } from '../../core/docs-api.service';

/** Fiche technique d'un plugin + pages de sa documentation (Markdown converti et nettoyé par l'API). */
@Component({
  selector: 'app-plugin-doc',
  imports: [TranslatePipe, UiTabs, UiTab, UiCard, UiCardHeader, UiBadge, UiAlert, UiRichText],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (sheet.error()) {
      <ui-alert tone="danger">{{ 'Documentation indisponible pour ce plugin.' | t }}</ui-alert>
    } @else if (sheet.value(); as s) {
      <header class="head">
        <h1>{{ s.name }}</h1>
        <span class="badges">
          <ui-badge tone="primary" pill>v{{ s.version }}</ui-badge>
          <ui-badge tone="neutral" pill>{{ types[s.type] | t }}</ui-badge>
          @if (!s.enabled) { <ui-badge tone="warning" pill>{{ 'Désactivé' | t }}</ui-badge> }
        </span>
      </header>
      <p class="muted">{{ s.vendor }} · <code>{{ s.id }}</code> · {{ 'cœur requis : {constraint}' | t: { constraint: s.core } }}</p>

      <ui-tabs [ariaLabel]="'Documentation du plugin' | t" [(selectedIndex)]="tab">
        <ui-tab [label]="'Fiche technique' | t">
          <div class="sheet">
            @if (s.description) { <p>{{ s.description }}</p> }

            @if (s.backend; as b) {
              <ui-card appearance="outlined">
                <strong uiCardHeader>{{ 'API (Symfony)' | t }}</strong>
                <dl class="facts">
                  <dt>{{ 'Préfixe' | t }}</dt><dd><code>{{ b.apiPrefix }}</code></dd>
                  <dt>{{ 'Bundle' | t }}</dt><dd><code>{{ b.bundle }}</code></dd>
                  <dt>{{ 'Espace de noms' | t }}</dt><dd><code>{{ b.namespace }}</code></dd>
                </dl>
                @if (!s.enabled) {
                  <p class="muted">{{ 'Plugin désactivé : ses routes ne sont pas chargées et ne peuvent pas être listées.' | t }}</p>
                } @else {
                  <div class="table" role="region" [attr.aria-label]="'Routes d’API' | t" tabindex="0">
                    <table>
                      <thead><tr><th scope="col">{{ 'Méthode' | t }}</th><th scope="col">{{ 'Chemin' | t }}</th><th scope="col">{{ 'Droit exigé' | t }}</th></tr></thead>
                      <tbody>
                        @for (r of s.routes; track r.name) {
                          <tr>
                            <td><code>{{ r.methods.join(', ') }}</code></td>
                            <td><code>{{ r.path }}</code></td>
                            <td>
                              @for (p of r.permissions; track p) { <code class="perm">{{ p }}</code> }
                              @empty { <span class="muted">{{ 'Connexion seulement' | t }}</span> }
                            </td>
                          </tr>
                        } @empty {
                          <tr><td colspan="3" class="muted">{{ 'Aucune route.' | t }}</td></tr>
                        }
                      </tbody>
                    </table>
                  </div>
                }
              </ui-card>
            }

            @if (s.frontend; as f) {
              <ui-card appearance="outlined">
                <strong uiCardHeader>{{ 'Interface (Angular, Native Federation)' | t }}</strong>
                <dl class="facts">
                  <dt>{{ 'Remote' | t }}</dt><dd><code>{{ f.remote }}</code></dd>
                  @if (f.exposedModule) { <dt>{{ 'Module exposé' | t }}</dt><dd><code>{{ f.exposedModule }}</code></dd> }
                  @if (f.widgetsModule) { <dt>{{ 'Module des widgets' | t }}</dt><dd><code>{{ f.widgetsModule }}</code></dd> }
                </dl>
                @if (f.widgets.length > 0) {
                  <p>{{ 'Widgets du tableau de bord :' | t }}</p>
                  <ul class="list">
                    @for (w of f.widgets; track w.code) {
                      <li><strong>{{ w.title }}</strong> — <code>{{ w.type }}</code>
                        @if (w.permission) { · droit <code>{{ w.permission }}</code> }</li>
                    }
                  </ul>
                }
                <ul class="list">
                  @for (p of f.pages; track p.route) {
                    <li><strong>{{ p.label }}</strong> — <code>{{ p.route }}</code>
                      @if (p.permission) { · droit <code>{{ p.permission }}</code> }</li>
                  }
                </ul>
              </ui-card>
            }

            <ui-card appearance="outlined">
              <strong uiCardHeader>{{ 'Droits' | t }}</strong>
              <ul class="list">
                @for (p of s.permissions; track p.code) {
                  <li><code>{{ p.code }}</code> — {{ p.label }} @if (p.description) { <span class="muted">· {{ p.description }}</span> }</li>
                } @empty { <li class="muted">{{ 'Aucun droit déclaré.' | t }}</li> }
              </ul>
            </ui-card>

            <ui-card appearance="outlined">
              <strong uiCardHeader>{{ 'Rôles fournis' | t }}</strong>
              <ul class="list">
                @for (r of s.roles; track r.code) {
                  <li><strong>{{ r.name }}</strong> (<code>{{ r.code }}</code>)
                    @if (r.description) { <span class="muted">· {{ r.description }}</span> }
                    <br />{{ 'Droits :' | t }} @for (p of r.permissions; track p) { <code class="perm">{{ p }}</code> }</li>
                } @empty { <li class="muted">{{ 'Aucun rôle fourni : attribuez ses droits via vos propres rôles.' | t }}</li> }
              </ul>
            </ui-card>
          </div>
        </ui-tab>
        @for (page of s.pages; track page.slug; let i = $index) {
          <ui-tab [label]="page.title">
            @if (tab() === i + 1) {
              @if (content.value(); as c) {
                <ui-rich-text class="prose" [html]="c.html" externalLinks="_blank" />
              } @else if (content.error()) {
                <ui-alert tone="danger">{{ 'Page indisponible.' | t }}</ui-alert>
              }
            }
          </ui-tab>
        } @empty {}
      </ui-tabs>
      @if (s.pages.length === 0) {
        <p class="muted">{{ 'L’éditeur n’a pas fourni de documentation (dossier docs/ du paquet).' | t }}</p>
      }
    }
  `,
  styles: `
    .head { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; }
    .head h1 { margin: 0; }
    .badges { display: inline-flex; flex-wrap: wrap; gap: 0.25rem; }
    .muted { color: var(--ui-color-text-muted); }
    .sheet { display: grid; gap: 1rem; margin-top: 1rem; max-width: 64rem; }
    .facts { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 0.35rem 1rem; margin: 0 0 1rem; }
    .facts dt { color: var(--ui-color-text-muted); }
    .facts dd { margin: 0; overflow-wrap: anywhere; }
    .list { margin: 0; padding-inline-start: 1.25rem; display: grid; gap: 0.4rem; }
    .perm { margin-inline-end: 0.35rem; }
    code { font-family: var(--ui-font-family-mono); font-size: 0.85em; }
    .table { overflow-x: auto; }
    table { border-collapse: collapse; width: 100%; }
    th, td { text-align: start; vertical-align: top; padding: 0.4rem 0.6rem; border-bottom: 1px solid var(--ui-color-border); }
    th { color: var(--ui-color-text-muted); font-weight: var(--ui-font-weight-medium); }
    .prose { display: block; max-width: 56rem; margin-top: 1rem; }
  `,
})
export class PluginDoc {
  private readonly api = inject(DocsApiService);
  protected readonly types = PLUGIN_TYPE_LABELS;

  /** Paramètre de route :pluginId (withComponentInputBinding). */
  readonly pluginId = input.required<string>();
  protected readonly tab = signal(0);

  protected readonly sheet = rxResource({
    params: () => this.pluginId(),
    stream: ({ params }) => {
      this.tab.set(0);
      return this.api.plugin(params);
    },
  });
  /** Page affichée : onglet 1..n → pages[0..n-1] (chargée à la demande). */
  private readonly selectedPage = computed(() => {
    const pages = this.sheet.value()?.pages ?? [];
    return this.tab() > 0 ? pages[this.tab() - 1]?.slug : undefined;
  });
  protected readonly content = rxResource({
    params: () => {
      const slug = this.selectedPage();
      return slug ? { id: this.pluginId(), slug } : undefined;
    },
    stream: ({ params }) => this.api.page(params.id, params.slug),
  });
}
