import { I18n, TranslatePipe } from 'icc-sdk';
import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import {
  UiAlert, UiBadge, UiButton, UiCell, UiCheckbox, UiDialog, UiDialogFooter, UiSwitch, UiTable, UiTableColumn, UiTableEmpty,
  UiTextField,
} from 'ic-angular-uikit';
import { Subject, debounceTime, distinctUntilChanged } from 'rxjs';
import { AdminApiService, AdminRole, AdminUser, apiError } from '../../../core/admin-api.service';
import { AuthService } from '../../../core/auth.service';

type Editing = { readonly mode: 'create' } | { readonly mode: 'edit'; readonly user: AdminUser };

@Component({
  selector: 'app-users-admin',
  imports: [TranslatePipe, 
    FormsModule, UiTable, UiCell, UiTableEmpty, UiBadge, UiButton, UiAlert, UiDialog, UiDialogFooter, UiTextField,
    UiCheckbox, UiSwitch,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="head">
      <h1>{{ 'Utilisateurs' | t }}</h1>
      <button uiButton icon="lucide:user-plus" (click)="openCreate()">{{ 'Nouvel utilisateur' | t }}</button>
    </header>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    <div class="toolbar">
      <ui-text-field [label]="'Rechercher' | t" type="search" prefixIcon="lucide:search" clearable [ngModel]="query()" (ngModelChange)="search($event)" />
    </div>

    <ui-table [data]="users()" [columns]="columns" [caption]="'Comptes' | t" paginated manualPagination [totalItems]="total()"
              [(page)]="page" [pageSize]="pageSize" [pageSizeOptions]="[pageSize]" (paginationChange)="load()">
      <ng-template uiCell="email" [uiCellOf]="users()" let-u>
        <strong>{{ u.displayName }}</strong>
        @if (u.displayName !== u.email) { <small class="muted block">{{ u.email }}</small> }
      </ng-template>
      <ng-template uiCell="roles" [uiCellOf]="users()" let-u>
        <span class="badges">
          @for (r of u.roles; track r.id) { <ui-badge [tone]="u.admin ? 'primary' : 'neutral'" pill>{{ r.name }}</ui-badge> }
        </span>
      </ng-template>
      <ng-template uiCell="enabled" let-value="value">
        <ui-badge [tone]="value ? 'success' : 'neutral'" dot pill>{{ (value ? 'Actif' : 'Désactivé') | t }}</ui-badge>
      </ng-template>
      <ng-template uiCell="lastLoginAt" let-value="value">
        {{ formatDate(value) }}
      </ng-template>
      <ng-template uiCell="actions" [uiCellOf]="users()" let-u>
        <span class="actions">
          <button uiButton size="sm" variant="ghost" iconOnly icon="lucide:pencil" [attr.aria-label]="'Modifier {name}' | t: { name: u.email }" (click)="openEdit(u)"></button>
          <button uiButton size="sm" variant="ghost" iconOnly icon="lucide:key-round" [attr.aria-label]="'Nouveau mot de passe pour {name}' | t: { name: u.email }" (click)="passwordFor.set(u)"></button>
          <button uiButton size="sm" variant="ghost" iconOnly icon="lucide:trash-2" [attr.aria-label]="'Supprimer {name}' | t: { name: u.email }"
                  [disabled]="u.id === auth.currentUser()?.id" (click)="toDelete.set(u)"></button>
        </span>
      </ng-template>
      <ng-template uiTableEmpty><p>{{ 'Aucun compte ne correspond.' | t }}</p></ng-template>
    </ui-table>

    <!-- Création / modification -->
    <ui-dialog [title]="(editing()?.mode === 'create' ? 'Nouvel utilisateur' : 'Modifier l’utilisateur') | t" size="md"
               [open]="editing() !== null" (closed)="editing.set(null)">
      <form id="user-form" class="form" (ngSubmit)="save()">
        @if (editing()?.mode === 'create') {
          <ui-text-field [label]="'Adresse e-mail' | t" name="email" type="email" [(ngModel)]="email" required [maxLength]="180" />
          <ui-text-field [label]="'Mot de passe' | t" name="password" type="password" [(ngModel)]="password" required autocomplete="new-password"
                         [hint]="'12 caractères au moins, robuste et non compromis. À transmettre à l’utilisateur.' | t" />
        } @else {
          <ui-text-field [label]="'Adresse e-mail' | t" [value]="email()" readonly />
          <ui-switch name="enabled" [(ngModel)]="enabled" [disabled]="isSelf()">{{ 'Compte actif' | t }}</ui-switch>
        }
        <ui-text-field [label]="'Nom affiché' | t" name="displayName" [(ngModel)]="displayName" [maxLength]="80" />
        <fieldset class="roles">
          <legend>{{ 'Rôles' | t }}</legend>
          @for (role of roles(); track role.id) {
            <ui-checkbox [checked]="roleIds().has(role.id)" [disabled]="isSelf()" [description]="role.description"
                         (changed)="toggleRole(role.id, $event)">{{ role.name }}</ui-checkbox>
          }
          @if (isSelf()) { <p class="muted">{{ 'Vous ne pouvez pas changer vos propres rôles ni désactiver votre compte.' | t }}</p> }
        </fieldset>
        @if (formError()) { <ui-alert tone="danger">{{ formError() }}</ui-alert> }
      </form>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="editing.set(null)">{{ 'Annuler' | t }}</button>
        <button uiButton type="submit" form="user-form" icon="lucide:save" [loading]="saving()">{{ 'Enregistrer' | t }}</button>
      </footer>
    </ui-dialog>

    <!-- Nouveau mot de passe -->
    <ui-dialog [title]="'Nouveau mot de passe' | t" size="sm" [open]="passwordFor() !== null" (closed)="closePassword()">
      <form id="password-form" class="form" (ngSubmit)="savePassword()">
        <p>{{ 'Pour {email}.' | t: { email: passwordFor()?.email ?? '' } }}</p>
        <ui-text-field [label]="'Mot de passe' | t" name="newPassword" type="password" [(ngModel)]="password" required autocomplete="new-password"
                       [hint]="'12 caractères au moins, robuste et non compromis.' | t" />
        @if (formError()) { <ui-alert tone="danger">{{ formError() }}</ui-alert> }
      </form>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="closePassword()">{{ 'Annuler' | t }}</button>
        <button uiButton type="submit" form="password-form" [loading]="saving()">{{ 'Définir' | t }}</button>
      </footer>
    </ui-dialog>

    <!-- Suppression -->
    <ui-dialog [title]="'Supprimer le compte ?' | t" size="sm" [open]="toDelete() !== null" (closed)="toDelete.set(null)">
      <p>{{ 'Le compte {email} et ses données liées seront supprimés. Pour seulement bloquer l’accès, désactivez-le.' | t: { email: toDelete()?.email ?? '' } }}</p>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="toDelete.set(null)">{{ 'Annuler' | t }}</button>
        <button uiButton variant="danger" (click)="confirmDelete()">{{ 'Supprimer' | t }}</button>
      </footer>
    </ui-dialog>
  `,
  styles: `
    .head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
    .toolbar { max-width: 28rem; margin-block: 1rem; }
    .form { display: grid; gap: 1rem; }
    .roles { display: grid; gap: 0.5rem; margin: 0; padding: 0; border: 0; }
    .roles legend { margin-bottom: 0.5rem; font-weight: var(--ui-font-weight-medium); }
    .badges, .actions { display: inline-flex; flex-wrap: wrap; gap: 0.25rem; }
    .muted { color: var(--ui-color-text-muted); }
    .block { display: block; }
  `,
})
export class UsersAdmin {
  private readonly i18n = inject(I18n);
  protected readonly auth = inject(AuthService);
  private readonly api = inject(AdminApiService);
  private readonly queries = new Subject<string>();

  protected readonly pageSize = 25;
  protected readonly query = signal('');
  protected readonly page = signal(1);
  protected readonly users = signal<AdminUser[]>([]);
  protected readonly total = signal(0);
  protected readonly roles = signal<AdminRole[]>([]);
  protected readonly notice = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);

  protected readonly editing = signal<Editing | null>(null);
  protected readonly passwordFor = signal<AdminUser | null>(null);
  protected readonly toDelete = signal<AdminUser | null>(null);
  protected readonly email = signal('');
  protected readonly displayName = signal('');
  protected readonly password = signal('');
  protected readonly enabled = signal(true);
  protected readonly roleIds = signal<ReadonlySet<string>>(new Set());
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);
  protected readonly isSelf = computed(() => {
    const e = this.editing();
    return e?.mode === 'edit' && e.user.id === this.auth.currentUser()?.id;
  });

  protected readonly columns: UiTableColumn<AdminUser>[] = [
    { key: 'email', header: this.i18n.t('Utilisateur') },
    { key: 'roles', header: this.i18n.t('Rôles') },
    { key: 'enabled', header: this.i18n.t('État') },
    { key: 'lastLoginAt', header: this.i18n.t('Dernière connexion') },
    { key: 'actions', header: this.i18n.t('Actions'), align: 'end' },
  ];

  constructor() {
    this.queries.pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed(inject(DestroyRef))).subscribe(() => {
      this.page.set(1);
      this.load();
    });
    this.api.roles().subscribe((roles) => this.roles.set(roles));
    this.load();
  }

  /** Date courte en français (Intl natif : pas de données de locale Angular à partager entre remotes). */
  protected formatDate(value: unknown): string {
    return typeof value === 'string' ? this.i18n.date(value, 'short') : this.i18n.t('Jamais');
  }

  protected search(query: string): void {
    this.query.set(query);
    this.queries.next(query);
  }

  protected load(): void {
    this.api.users(this.query(), this.page(), this.pageSize).subscribe({
      next: (r) => {
        this.users.set(r.items);
        this.total.set(r.total);
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.i18n) }),
    });
  }

  protected openCreate(): void {
    this.reset();
    const member = this.roles().find((r) => r.system && !r.allPermissions);
    this.roleIds.set(new Set(member ? [member.id] : []));
    this.editing.set({ mode: 'create' });
  }

  protected openEdit(user: AdminUser): void {
    this.reset();
    this.email.set(user.email);
    this.displayName.set(user.displayName === user.email ? '' : user.displayName);
    this.enabled.set(user.enabled);
    this.roleIds.set(new Set(user.roles.map((r) => r.id)));
    this.editing.set({ mode: 'edit', user });
  }

  protected toggleRole(id: string, checked: boolean): void {
    const next = new Set(this.roleIds());
    if (checked) {
      next.add(id);
    } else {
      next.delete(id);
    }
    this.roleIds.set(next);
  }

  protected save(): void {
    const editing = this.editing();
    if (!editing) {
      return;
    }
    this.saving.set(true);
    this.formError.set(null);
    const roleIds = [...this.roleIds()];
    const request =
      editing.mode === 'create'
        ? this.api.createUser({ email: this.email(), displayName: this.displayName(), password: this.password(), roleIds })
        : this.api.updateUser(editing.user.id, { displayName: this.displayName(), enabled: this.enabled(), roleIds });
    request.subscribe({
      next: (u) => {
        this.saving.set(false);
        this.editing.set(null);
        this.notice.set({ tone: 'success', text: editing.mode === 'create' ? this.i18n.t('Compte {email} créé.', { email: u.email }) : this.i18n.t('Compte {email} modifié.', { email: u.email }) });
        this.load();
      },
      error: (e: unknown) => {
        this.saving.set(false);
        this.formError.set(apiError(e, this.i18n));
      },
    });
  }

  protected savePassword(): void {
    const user = this.passwordFor();
    if (!user) {
      return;
    }
    this.saving.set(true);
    this.formError.set(null);
    this.api.setPassword(user.id, this.password()).subscribe({
      next: () => {
        this.saving.set(false);
        this.closePassword();
        this.notice.set({ tone: 'success', text: this.i18n.t('Mot de passe de {email} redéfini.', { email: user.email }) });
      },
      error: (e: unknown) => {
        this.saving.set(false);
        this.formError.set(apiError(e, this.i18n));
      },
    });
  }

  protected closePassword(): void {
    this.passwordFor.set(null);
    this.password.set('');
    this.formError.set(null);
  }

  protected confirmDelete(): void {
    const user = this.toDelete();
    this.toDelete.set(null);
    if (user) {
      this.api.deleteUser(user.id).subscribe({
        next: () => {
          this.notice.set({ tone: 'success', text: this.i18n.t('Compte {email} supprimé.', { email: user.email }) });
          this.load();
        },
        error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e, this.i18n) }),
      });
    }
  }

  private reset(): void {
    this.email.set('');
    this.displayName.set('');
    this.password.set('');
    this.enabled.set(true);
    this.formError.set(null);
  }
}
