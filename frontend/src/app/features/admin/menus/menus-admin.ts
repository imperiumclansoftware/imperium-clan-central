import { I18n, TranslatePipe, i18nKey } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import {
  UiAlert, UiBadge, UiButton, UiCard, UiCardHeader, UiDialog, UiDialogFooter, UiIcon, UiMenuItem, UiSelect, UiSelectOption,
  UiSubmenu, UiSwitch, UiTextField,
} from 'ic-angular-uikit';
import { AdminApiService, AdminMenuItem, MenuConfig, MenuItemKind, apiError } from '../../../core/admin-api.service';
import { MenuPosition, MenuService } from '../../../core/menu.service';
import { appIcon } from '../../../core/icons';

interface Zone {
  readonly position: MenuPosition;
  readonly label: string;
  readonly hint: string;
  /** Phrases entières (l'ordre des mots varie selon la langue) */
  readonly moveTo: string;
  readonly add: string;
}

const ZONES: readonly Zone[] = [
  { position: 'header', label: i18nKey('Menu principal'), hint: i18nKey('Barre du haut'), moveTo: i18nKey('Vers le menu principal (barre du haut)'), add: i18nKey('Ajouter au menu principal') },
  { position: 'left', label: i18nKey('Menu secondaire'), hint: i18nKey('Colonne de gauche'), moveTo: i18nKey('Vers le menu secondaire (colonne de gauche)'), add: i18nKey('Ajouter au menu secondaire') },
  { position: 'right', label: i18nKey('Menu alternatif'), hint: i18nKey('Colonne de droite'), moveTo: i18nKey('Vers le menu alternatif (colonne de droite)'), add: i18nKey('Ajouter au menu alternatif') },
  { position: 'footer', label: i18nKey('Pied de page'), hint: i18nKey('Bas de chaque page'), moveTo: i18nKey('Vers le pied de page (bas de chaque page)'), add: i18nKey('Ajouter au pied de page') },
];

@Component({
  selector: 'app-menus-admin',
  imports: [TranslatePipe, 
    FormsModule, UiCard, UiCardHeader, UiBadge, UiButton, UiAlert, UiDialog, UiDialogFooter, UiTextField, UiSelect, UiSwitch, UiIcon,
    UiSubmenu, UiMenuItem,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <h1>{{ 'Menus' | t }}</h1>
    <p class="muted">
      {{ 'Glissez une entrée d’une zone à l’autre (ou utilisez « Déplacer »), et réordonnez-la avec les flèches.
      Chaque entrée n’est affichée qu’aux utilisateurs qui ont accès à sa page (et le droit éventuellement demandé).
      Les entrées des plugins sont ajoutées à leur installation et retirées à leur désinstallation.' | t }}
    </p>
    <p class="sr-only" aria-live="polite">{{ announcement() }}</p>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    <div class="zones">
      @for (zone of zones; track zone.position) {
        <ui-card appearance="outlined">
          <div uiCardHeader class="zone-head">
            <span><strong>{{ zone.label | t }}</strong> <small class="muted">· {{ zone.hint | t }}</small></span>
            <button uiButton size="sm" variant="ghost" iconOnly icon="fa:plus" [attr.aria-label]="zone.add | t" (click)="open(null, zone.position)"></button>
          </div>
          <ol class="items" [class.items--target]="dropZone() === zone.position"
              (dragover)="dragOver($event, zone.position, lists()[zone.position].length)"
              (dragleave)="dragLeave($event, zone.position)" (drop)="drop($event)">
            @for (item of lists()[zone.position]; track item.id; let i = $index, last = $last) {
              <li class="item" [class.item--off]="!item.enabled" [class.item--dragged]="dragged()?.id === item.id"
                  [class.item--before]="dropZone() === zone.position && dropIndex() === i && dragged()?.id !== item.id"
                  draggable="true" (dragstart)="dragStart($event, item)" (dragend)="dragEnd()"
                  (dragover)="dragOver($event, zone.position, i)">
                <ui-icon class="grip" name="fa:grip-vertical" aria-hidden="true" />
                <ui-icon [name]="iconOf(item.icon)" />
                <span class="item__text">
                  <strong>{{ item.label }}</strong>
                  <small class="muted">{{ describe(item) }}</small>
                  <span class="badges">
                    @if (!item.enabled) { <ui-badge tone="neutral" pill>{{ 'Masquée' | t }}</ui-badge> }
                    @if (item.permission) { <ui-badge tone="neutral" pill>{{ item.permission }}</ui-badge> }
                    @if (item.source !== 'custom' && item.source !== 'core') { <ui-badge tone="primary" pill>{{ item.source }}</ui-badge> }
                  </span>
                </span>
                <span class="item__actions">
                  <button uiButton size="sm" variant="ghost" iconOnly icon="fa:arrow-up" [disabled]="i === 0"
                          [attr.aria-label]="'Monter {name}' | t: { name: item.label }" (click)="moveTo(item, zone.position, i - 1)"></button>
                  <button uiButton size="sm" variant="ghost" iconOnly icon="fa:arrow-down" [disabled]="last"
                          [attr.aria-label]="'Descendre {name}' | t: { name: item.label }" (click)="moveTo(item, zone.position, i + 1)"></button>
                  <ui-submenu [label]="'Déplacer' | t" icon="fa:right-left" class="move">
                    @for (other of zones; track other.position) {
                      @if (other.position !== zone.position) {
                        <button uiMenuItem (click)="moveTo(item, other.position, lists()[other.position].length)">
                          {{ other.moveTo | t }}
                        </button>
                      }
                    }
                  </ui-submenu>
                  <button uiButton size="sm" variant="ghost" iconOnly icon="fa:pencil" [attr.aria-label]="'Modifier {name}' | t: { name: item.label }" (click)="open(item, item.position)"></button>
                  <button uiButton size="sm" variant="ghost" iconOnly icon="fa:trash-can" [attr.aria-label]="'Supprimer {name}' | t: { name: item.label }" (click)="remove(item)"></button>
                </span>
              </li>
            } @empty {
              <li class="muted empty">{{ 'Aucune entrée : cette zone est masquée. Glissez une entrée ici.' | t }}</li>
            }
          </ol>
        </ui-card>
      }
    </div>

    <ui-dialog [title]="editing() ? 'Modifier l’entrée' : 'Nouvelle entrée'" size="md" [open]="dialogOpen()" (closed)="dialogOpen.set(false)">
      <form id="menu-form" class="form" (ngSubmit)="save()">
        <ui-select [label]="'Emplacement' | t" name="position" [options]="positionOptions" [(ngModel)]="position" />
        <ui-text-field [label]="'Libellé' | t" name="label" [(ngModel)]="label" required [maxLength]="60" />
        <ui-select [label]="'Type' | t" name="kind" [options]="kindOptions" [ngModel]="kind()" (ngModelChange)="setKind($event)" />
        @switch (kind()) {
          @case ('page') { <ui-select [label]="'Page' | t" name="target" [options]="pageOptions()" [(ngModel)]="target" /> }
          @case ('plugin') { <ui-select [label]="'Page de plugin' | t" name="target" [options]="pluginOptions()" [(ngModel)]="target" [placeholder]="'Aucun plugin installé' | t" /> }
          @case ('url') { <ui-text-field [label]="'Adresse' | t" name="target" type="url" [(ngModel)]="target" [placeholder]="'https://…' | t" [hint]="'Ouverte dans un nouvel onglet.' | t" /> }
        }
        <ui-select [label]="'Icône' | t" name="icon" [options]="iconOptions()" [(ngModel)]="icon" [icon]="iconOf(icon())" />
        <ui-select [label]="'Droit requis' | t" name="permission" [options]="permissionOptions()" [(ngModel)]="permission"
                   [hint]="'En plus de l’accès à la page elle-même.' | t" />
        <ui-switch name="enabled" [(ngModel)]="enabled">{{ 'Visible' | t }}</ui-switch>
        @if (formError()) { <ui-alert tone="danger">{{ formError() }}</ui-alert> }
      </form>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="dialogOpen.set(false)">{{ 'Annuler' | t }}</button>
        <button uiButton type="submit" form="menu-form" icon="fa:floppy-disk" [loading]="saving()">{{ 'Enregistrer' | t }}</button>
      </footer>
    </ui-dialog>
  `,
  styles: `
    .zones { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(22rem, 100%), 1fr)); margin-top: 1rem; }
    .zone-head { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; }
    .items { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.5rem; }
    .item { display: grid; grid-template-columns: auto auto minmax(0, 1fr); align-items: center; gap: 0.75rem; padding: 0.5rem; border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-md); }
    .item--off { opacity: 0.6; }
    .item[draggable='true'] { cursor: grab; }
    .item--dragged { opacity: 0.4; }
    .item--before { box-shadow: 0 -3px 0 0 var(--ui-color-primary); }
    .items { min-height: 3rem; border-radius: var(--ui-radius-md); transition: background-color var(--ui-duration-fast); }
    .items--target { background: var(--ui-color-primary-subtle); outline: 2px dashed var(--ui-color-primary); outline-offset: 4px; }
    .grip { color: var(--ui-color-text-muted); }
    .move { font-size: 0.8rem; }
    .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .item__text { display: grid; min-width: 0; }
    .item__text small { overflow-wrap: anywhere; }
    /* Actions sur leur propre ligne : les colonnes sont étroites (4 zones côte à côte). */
    .item__actions { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; justify-content: end; gap: 0.25rem; padding-top: 0.35rem; border-top: 1px solid var(--ui-color-border); }
    .badges { display: inline-flex; flex-wrap: wrap; gap: 0.25rem; margin-top: 0.25rem; }
    .empty { padding: 0.5rem; }
    .muted { color: var(--ui-color-text-muted); }
    .form { display: grid; gap: 1rem; }
  `,
})
export class MenusAdmin {
  private readonly i18n = inject(I18n);
  private readonly api = inject(AdminApiService);
  private readonly menus = inject(MenuService);

  protected readonly zones = ZONES;
  protected readonly config = signal<MenuConfig | null>(null);
  protected readonly lists = computed<Record<MenuPosition, AdminMenuItem[]>>(() => {
    const result: Record<MenuPosition, AdminMenuItem[]> = { header: [], left: [], right: [], footer: [] };
    for (const item of [...(this.config()?.items ?? [])].sort((a, b) => a.order - b.order)) {
      result[item.position].push(item);
    }
    return result;
  });
  protected readonly notice = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);
  protected readonly announcement = signal('');
  protected readonly dragged = signal<AdminMenuItem | null>(null);
  protected readonly dropZone = signal<MenuPosition | null>(null);
  protected readonly dropIndex = signal(0);

  protected readonly dialogOpen = signal(false);
  protected readonly editing = signal<AdminMenuItem | null>(null);
  protected readonly position = signal<MenuPosition>('header');
  protected readonly label = signal('');
  protected readonly kind = signal<MenuItemKind>('page');
  protected readonly target = signal('');
  protected readonly icon = signal('link');
  protected readonly permission = signal('');
  protected readonly enabled = signal(true);
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);

  protected readonly positionOptions: UiSelectOption<MenuPosition>[] = ZONES.map((z) => ({ value: z.position, label: `${this.i18n.t(z.label)} (${this.i18n.t(z.hint)})` }));
  protected readonly kindOptions: UiSelectOption<MenuItemKind>[] = [
    { value: 'page', label: this.i18n.t('Page de l’application') },
    { value: 'plugin', label: this.i18n.t('Page d’un plugin') },
    { value: 'url', label: this.i18n.t('Lien externe') },
  ];
  protected readonly pageOptions = computed<UiSelectOption<string>[]>(() => (this.config()?.options.pages ?? []).map((p) => ({ value: p.target, label: p.label })));
  protected readonly pluginOptions = computed<UiSelectOption<string>[]>(() => (this.config()?.options.pluginPages ?? []).map((p) => ({ value: p.target, label: p.label })));
  protected readonly iconOf = appIcon;
  protected readonly iconOptions = computed<UiSelectOption<string>[]>(() => (this.config()?.options.icons ?? []).map((i) => ({ value: i, label: i })));
  protected readonly permissionOptions = computed<UiSelectOption<string>[]>(() => [
    { value: '', label: this.i18n.t('Aucun') },
    ...(this.config()?.options.permissions ?? []).map((p) => ({ value: p.code, label: `${p.label} (${p.code})` })),
  ]);

  constructor() {
    this.load();
  }

  protected describe(item: AdminMenuItem): string {
    switch (item.kind) {
      case 'page':
        return this.i18n.t('Page {target}', { target: item.target });
      case 'plugin':
        return this.i18n.t('Plugin /p/{target}', { target: item.target });
      default:
        return item.target;
    }
  }

  protected setKind(kind: MenuItemKind): void {
    this.kind.set(kind);
    this.target.set(kind === 'page' ? (this.pageOptions()[0]?.value ?? '') : kind === 'plugin' ? (this.pluginOptions()[0]?.value ?? '') : 'https://');
  }

  protected open(item: AdminMenuItem | null, position: MenuPosition): void {
    this.editing.set(item);
    this.position.set(item?.position ?? position);
    this.label.set(item?.label ?? '');
    this.kind.set(item?.kind ?? 'page');
    this.target.set(item?.target ?? (this.pageOptions()[0]?.value ?? '/'));
    this.icon.set(item?.icon ?? 'link');
    this.permission.set(item?.permission ?? '');
    this.enabled.set(item?.enabled ?? true);
    this.formError.set(null);
    this.dialogOpen.set(true);
  }

  protected save(): void {
    this.saving.set(true);
    this.formError.set(null);
    this.api
      .saveMenuItem(this.editing()?.id ?? null, {
        position: this.position(),
        label: this.label(),
        kind: this.kind(),
        target: this.target().trim(),
        icon: this.icon() || null,
        permission: this.permission() || null,
        enabled: this.enabled(),
      })
      .subscribe({
        next: () => {
          this.saving.set(false);
          this.dialogOpen.set(false);
          this.load(true);
        },
        error: (e: unknown) => {
          this.saving.set(false);
          this.formError.set(apiError(e, this.i18n));
        },
      });
  }

  /** Place une entrée dans une zone à son rang final (même zone = réordonner), puis enregistre l'ordre complet. */
  protected moveTo(item: AdminMenuItem, position: MenuPosition, index: number): void {
    const lists = this.lists();
    const order: Record<MenuPosition, string[]> = { header: [], left: [], right: [], footer: [] };
    for (const zone of ZONES) {
      order[zone.position] = lists[zone.position].map((i) => i.id).filter((id) => id !== item.id);
    }
    order[position].splice(Math.max(0, Math.min(index, order[position].length)), 0, item.id);
    this.api.orderMenus(order).subscribe({
      next: (config) => {
        this.config.set(config);
        if (item.position !== position) {
          const zone = ZONES.find((z) => z.position === position);
          this.announcement.set(this.i18n.t('« {name} » déplacée vers : {zone}.', { name: item.label, zone: this.i18n.t(zone?.label ?? position) }));
        }
        void this.menus.load();
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.i18n) }),
    });
  }

  protected dragStart(event: DragEvent, item: AdminMenuItem): void {
    this.dragged.set(item);
    event.dataTransfer?.setData('text/plain', item.id);
    if (event.dataTransfer) {
      event.dataTransfer.effectAllowed = 'move';
    }
  }

  protected dragOver(event: DragEvent, position: MenuPosition, index: number): void {
    if (!this.dragged()) {
      return;
    }
    event.preventDefault(); // autorise le dépôt
    event.stopPropagation(); // l'entrée survolée précise le rang donné par la liste
    this.dropZone.set(position);
    this.dropIndex.set(index);
  }

  protected dragLeave(event: DragEvent, position: MenuPosition): void {
    const next = event.relatedTarget as Node | null;
    if (this.dropZone() === position && !(next && (event.currentTarget as Node).contains(next))) {
      this.dropZone.set(null);
    }
  }

  protected drop(event: DragEvent): void {
    event.preventDefault();
    const item = this.dragged();
    const zone = this.dropZone();
    if (item && zone) {
      // dropIndex = « avant l'entrée n° i » de la liste affichée ; dans la même zone, retirer l'entrée
      // déplacée décale d'un rang celles qui la suivaient.
      const current = this.lists()[zone].findIndex((i) => i.id === item.id);
      const index = this.dropIndex();
      this.moveTo(item, zone, current !== -1 && current < index ? index - 1 : index);
    }
    this.dragEnd();
  }

  protected dragEnd(): void {
    this.dragged.set(null);
    this.dropZone.set(null);
  }

  protected remove(item: AdminMenuItem): void {
    this.api.deleteMenuItem(item.id).subscribe({
      next: () => {
        this.notice.set({ tone: 'success', text: this.i18n.t('Entrée « {name} » supprimée.', { name: item.label }) });
        this.load(true);
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.i18n) }),
    });
  }

  private load(refreshMenus = false): void {
    this.api.menus().subscribe({
      next: (config) => this.config.set(config),
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.i18n) }),
    });
    if (refreshMenus) {
      void this.menus.load(); // l'interface reflète aussitôt la nouvelle configuration
    }
  }
}
