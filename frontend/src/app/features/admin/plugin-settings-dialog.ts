import { ChangeDetectionStrategy, Component, effect, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { UiAlert, UiButton, UiCheckbox, UiDialog, UiDialogFooter, UiSelect, UiSelectOption, UiTextField } from 'ic-angular-uikit';
import { I18n, TranslatePipe } from 'icc-sdk';
import { apiError } from '../../core/admin-api.service';
import { InstalledPlugin, PluginAdminService, PluginSettingField } from '../../core/plugin-admin.service';

type Value = string | number | boolean | null;

/**
 * Réglages d'un plugin (champ « settings » de son manifeste), formulaire généré.
 * Secrets : jamais affichés ; laisser vide conserve la valeur, « Effacer » la supprime.
 */
@Component({
  selector: 'app-plugin-settings-dialog',
  imports: [FormsModule, TranslatePipe, UiDialog, UiDialogFooter, UiTextField, UiCheckbox, UiSelect, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-dialog [title]="'Réglages : {name}' | t: { name: plugin()?.name ?? '' }" size="md" [open]="plugin() !== null" (closed)="closed.emit()">
      @if (error(); as e) {
        <ui-alert tone="danger">{{ e }}</ui-alert>
      }
      <form id="plugin-settings" class="form" (ngSubmit)="save()">
        @for (field of fields(); track field.code) {
          @switch (field.type) {
            @case ('boolean') {
              <ui-checkbox [checked]="values()[field.code] === true" (changed)="set(field.code, $event)">{{ field.label }}</ui-checkbox>
              @if (field.description) { <small class="muted">{{ field.description }}</small> }
            }
            @case ('choice') {
              <ui-select [label]="field.label" [name]="field.code" [options]="options(field)" [ngModel]="values()[field.code] ?? ''"
                         (ngModelChange)="set(field.code, $event || null)" [hint]="field.description ?? ''" [required]="field.required ?? false" />
            }
            @case ('secret') {
              <ui-text-field [label]="field.label" [name]="field.code" type="password" autocomplete="off" [maxLength]="field.maxLength ?? 255"
                             [ngModel]="values()[field.code] ?? ''" (ngModelChange)="set(field.code, $event)" [required]="(field.required ?? false) && !field.isSet"
                             [placeholder]="field.isSet ? ('Renseigné : laisser vide pour le conserver' | t) : ''" [hint]="field.description ?? ''" />
              @if (field.isSet && !field.required) {
                <ui-checkbox [checked]="values()[field.code] === null" (changed)="set(field.code, $event ? null : '')">{{ 'Effacer la valeur enregistrée' | t }}</ui-checkbox>
              }
            }
            @case ('integer') {
              <ui-text-field [label]="field.label" [name]="field.code" type="number" [ngModel]="values()[field.code] ?? ''"
                             (ngModelChange)="set(field.code, $event === '' || $event === null ? null : +$event)" [required]="field.required ?? false"
                             [hint]="bounds(field)" />
            }
            @default {
              <ui-text-field [label]="field.label" [name]="field.code" [type]="field.type === 'url' ? 'url' : 'text'" [maxLength]="field.maxLength ?? 255"
                             [ngModel]="values()[field.code] ?? ''" (ngModelChange)="set(field.code, $event)" [required]="field.required ?? false"
                             [hint]="field.description ?? ''" />
            }
          }
        }
      </form>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="closed.emit()">{{ 'Annuler' | t }}</button>
        <button uiButton type="submit" form="plugin-settings" icon="fa:floppy-disk" [loading]="saving()">{{ 'Enregistrer' | t }}</button>
      </footer>
    </ui-dialog>
  `,
  styles: `
    .form { display: grid; gap: 1rem; }
    .muted { color: var(--ui-color-text-muted); margin-block-start: -0.75rem; }
  `,
})
export class PluginSettingsDialog {
  readonly plugin = input<InstalledPlugin | null>(null);
  readonly closed = output();
  readonly saved = output<boolean>();

  private readonly api = inject(PluginAdminService);
  private readonly i18n = inject(I18n);
  protected readonly fields = signal<readonly PluginSettingField[]>([]);
  protected readonly values = signal<Record<string, Value>>({});
  protected readonly saving = signal(false);
  protected readonly error = signal<string | null>(null);

  constructor() {
    effect(() => {
      const plugin = this.plugin();
      this.fields.set([]);
      this.error.set(null);
      if (plugin) {
        this.api.settings(plugin.id).subscribe({
          next: (state) => this.apply(state.settings),
          error: (e: unknown) => this.error.set(apiError(e, this.i18n)),
        });
      }
    });
  }

  protected set(code: string, value: Value): void {
    this.values.update((v) => ({ ...v, [code]: value }));
  }

  protected options(field: PluginSettingField): UiSelectOption<string>[] {
    const choices = (field.choices ?? []).map((c) => ({ value: c.value, label: c.label }));
    return field.required ? choices : [{ value: '', label: this.i18n.t('Valeur par défaut') }, ...choices];
  }

  protected bounds(field: PluginSettingField): string {
    const parts = [field.description ?? ''];
    if (field.min !== undefined || field.max !== undefined) {
      parts.push(this.i18n.t('Entre {min} et {max}.', { min: field.min ?? '…', max: field.max ?? '…' }));
    }
    return parts.filter((p) => p !== '').join(' ');
  }

  protected save(): void {
    const plugin = this.plugin();
    if (!plugin) return;
    this.saving.set(true);
    this.error.set(null);
    this.api.saveSettings(plugin.id, this.values()).subscribe({
      next: (state) => {
        this.saving.set(false);
        this.apply(state.settings);
        this.saved.emit(state.complete);
      },
      error: (e: unknown) => {
        this.saving.set(false);
        this.error.set(apiError(e, this.i18n));
      },
    });
  }

  private apply(fields: readonly PluginSettingField[]): void {
    this.fields.set(fields);
    // Secrets : champ vide (= inchangé) ; autres : valeur enregistrée, sinon défaut.
    this.values.set(Object.fromEntries(fields.map((f) => [f.code, f.type === 'secret' ? '' : (f.value ?? f.default ?? null)])));
  }
}
