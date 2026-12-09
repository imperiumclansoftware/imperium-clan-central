import { I18n, TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { UiAlert, UiBadge, UiButton, UiCard, UiCardHeader, UiCheckbox, UiDialog, UiDialogFooter, UiTextField, UiTextarea } from 'ic-angular-uikit';
import { forkJoin } from 'rxjs';
import { AdminApiService, AdminRole, PermissionGroup, apiError } from '../../../core/admin-api.service';
import { AuthService } from '../../../core/auth.service';

@Component({
  selector: 'app-roles-admin',
  imports: [TranslatePipe, FormsModule, UiCard, UiCardHeader, UiBadge, UiButton, UiAlert, UiDialog, UiDialogFooter, UiTextField, UiTextarea, UiCheckbox],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="head">
      <h1>{{ 'Rôles et droits' | t }}</h1>
      <button uiButton icon="lucide:plus" (click)="open(null)">{{ 'Nouveau rôle' | t }}</button>
    </header>
    <p class="muted">
      {{ 'Un rôle regroupe des droits ; attribuez les rôles aux comptes dans « Utilisateurs ». Les plugins peuvent ajouter leurs
      propres droits et rôles : ils apparaissent à leur installation et disparaissent à leur désinstallation.' | t }}
    </p>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    <div class="grid">
      @for (role of roles(); track role.id) {
        <ui-card appearance="outlined">
          <div uiCardHeader class="role-head">
            <strong>{{ role.name }}</strong>
            @if (role.sourceName) {
              <ui-badge tone="warning" pill>{{ 'Plugin {name}' | t: { name: role.sourceName } }}</ui-badge>
            } @else if (role.system) {
              <ui-badge tone="neutral" pill>{{ 'Système' | t }}</ui-badge>
            }
          </div>
          <p class="muted">{{ role.description || ('Sans description.' | t) }}</p>
          <p>
            @if (role.allPermissions) { {{ 'Tous les droits' | t }} } @else { {{ '{count} droit(s)' | t: { count: role.permissions.length } }} }
            · {{ '{count} utilisateur(s)' | t: { count: role.users } }}
          </p>
          <div class="actions">
            <button uiButton size="sm" variant="outline" icon="lucide:pencil" [disabled]="role.allPermissions || role.source !== 'core'"
                    [attr.title]="role.source !== 'core' ? ('Rôle fourni par le plugin : ses droits suivent ses versions' | t) : null" (click)="open(role)">{{ 'Modifier' | t }}</button>
            @if (!role.system) {
              <button uiButton size="sm" variant="ghost" icon="lucide:trash-2" (click)="toDelete.set(role)">{{ 'Supprimer' | t }}</button>
            }
          </div>
        </ui-card>
      }
    </div>

    <ui-dialog [title]="(editing() ? 'Modifier le rôle' : 'Nouveau rôle') | t" size="lg" [open]="dialogOpen()" (closed)="dialogOpen.set(false)">
      <form id="role-form" class="form" (ngSubmit)="save()">
        <ui-text-field [label]="'Nom' | t" name="name" [(ngModel)]="name" required [maxLength]="80" [readonly]="editing()?.system ?? false" />
        <ui-textarea [label]="'Description' | t" name="description" [(ngModel)]="description" [maxLength]="300" [rows]="2" />
        @for (group of groups(); track group.source) {
          <fieldset class="group">
            <legend>{{ group.name }}</legend>
            @for (p of group.permissions; track p.code) {
              <ui-checkbox [checked]="selected().has(p.code)" [disabled]="!canGrant(p.code)" [description]="p.description"
                           (changed)="toggle(p.code, $event)">{{ p.label }} <code class="code">{{ p.code }}</code></ui-checkbox>
            }
          </fieldset>
        }
        @if (formError()) { <ui-alert tone="danger">{{ formError() }}</ui-alert> }
      </form>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="dialogOpen.set(false)">{{ 'Annuler' | t }}</button>
        <button uiButton type="submit" form="role-form" icon="lucide:save" [loading]="saving()">{{ 'Enregistrer' | t }}</button>
      </footer>
    </ui-dialog>

    <ui-dialog [title]="'Supprimer le rôle ?' | t" size="sm" [open]="toDelete() !== null" (closed)="toDelete.set(null)">
      <p>{{ 'Le rôle {name} sera retiré de ses {count} utilisateur(s).' | t: { name: toDelete()?.name ?? '', count: toDelete()?.users ?? 0 } }}</p>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="toDelete.set(null)">{{ 'Annuler' | t }}</button>
        <button uiButton variant="danger" (click)="confirmDelete()">{{ 'Supprimer' | t }}</button>
      </footer>
    </ui-dialog>
  `,
  styles: `
    .head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
    .grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(18rem, 100%), 1fr)); margin-top: 1rem; }
    .role-head { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; }
    .actions { display: flex; gap: 0.5rem; flex-wrap: wrap; }
    .muted { color: var(--ui-color-text-muted); }
    .form { display: grid; gap: 1rem; }
    .group { display: grid; gap: 0.5rem; margin: 0; padding: 0.75rem 1rem; border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-md); }
    .group legend { padding-inline: 0.25rem; font-weight: var(--ui-font-weight-bold); }
    .code { margin-inline-start: 0.35rem; font-size: 0.75rem; color: var(--ui-color-text-muted); }
  `,
})
export class RolesAdmin {
  private readonly i18n = inject(I18n);
  private readonly api = inject(AdminApiService);
  private readonly auth = inject(AuthService);

  protected readonly roles = signal<AdminRole[]>([]);
  protected readonly groups = signal<PermissionGroup[]>([]);
  protected readonly notice = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);
  protected readonly dialogOpen = signal(false);
  protected readonly editing = signal<AdminRole | null>(null);
  protected readonly toDelete = signal<AdminRole | null>(null);
  protected readonly name = signal('');
  protected readonly description = signal('');
  protected readonly selected = signal<ReadonlySet<string>>(new Set());
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);

  constructor() {
    this.load();
  }

  /** Un gestionnaire ne peut accorder que des droits qu'il détient (règle vérifiée aussi par l'API). */
  protected canGrant(code: string): boolean {
    return this.auth.isAdmin() || this.auth.can(code) || this.selected().has(code);
  }

  protected open(role: AdminRole | null): void {
    this.editing.set(role);
    this.name.set(role?.name ?? '');
    this.description.set(role?.description ?? '');
    this.selected.set(new Set(role?.permissions ?? []));
    this.formError.set(null);
    this.dialogOpen.set(true);
  }

  protected toggle(code: string, checked: boolean): void {
    const next = new Set(this.selected());
    if (checked) {
      next.add(code);
    } else {
      next.delete(code);
    }
    this.selected.set(next);
  }

  protected save(): void {
    this.saving.set(true);
    this.formError.set(null);
    const role = this.editing();
    this.api.saveRole(role?.id ?? null, { name: this.name(), description: this.description(), permissions: [...this.selected()] }).subscribe({
      next: (saved) => {
        this.saving.set(false);
        this.dialogOpen.set(false);
        this.notice.set({ tone: 'success', text: this.i18n.t('Rôle « {name} » enregistré.', { name: saved.name }) });
        this.load();
      },
      error: (e: unknown) => {
        this.saving.set(false);
        this.formError.set(apiError(e, this.i18n));
      },
    });
  }

  protected confirmDelete(): void {
    const role = this.toDelete();
    this.toDelete.set(null);
    if (role) {
      this.api.deleteRole(role.id).subscribe({
        next: () => {
          this.notice.set({ tone: 'success', text: this.i18n.t('Rôle « {name} » supprimé.', { name: role.name }) });
          this.load();
        },
        error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.i18n) }),
      });
    }
  }

  private load(): void {
    forkJoin([this.api.roles(), this.api.permissions()]).subscribe({
      next: ([roles, groups]) => {
        this.roles.set(roles);
        this.groups.set(groups);
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.i18n) }),
    });
  }
}
