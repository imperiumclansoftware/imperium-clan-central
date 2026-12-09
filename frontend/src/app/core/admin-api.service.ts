import { I18n, i18nKey } from 'icc-sdk';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { MenuPosition } from './menu.service';
import { ThemeOption } from './site.service';

export interface SiteSettings {
  readonly siteName: string;
  readonly defaultTheme: string;
  readonly availableThemes: readonly string[];
  readonly themes: readonly ThemeOption[];
}

export interface SmtpSettings {
  readonly enabled: boolean;
  readonly host: string;
  readonly port: number;
  readonly encryption: 'tls' | 'ssl' | 'none';
  readonly username: string;
  readonly hasPassword: boolean;
  readonly fromAddress: string;
  readonly fromName: string;
  readonly encryptionKeyConfigured: boolean;
}

export interface SmtpSettingsInput extends Omit<SmtpSettings, 'hasPassword' | 'encryptionKeyConfigured'> {
  /** null = conserver, '' = effacer */
  readonly password: string | null;
}

export interface AdminUser {
  readonly id: string;
  readonly email: string;
  readonly displayName: string;
  readonly enabled: boolean;
  readonly admin: boolean;
  readonly roles: readonly { readonly id: string; readonly name: string }[];
  readonly createdAt: string;
  readonly lastLoginAt: string | null;
}

export interface AdminRole {
  readonly id: string;
  readonly name: string;
  readonly description: string;
  readonly system: boolean;
  /** « core » ou identifiant du plugin qui fournit ce rôle */
  readonly source: string;
  readonly sourceName: string | null;
  readonly allPermissions: boolean;
  readonly permissions: readonly string[];
  readonly users: number;
}

export interface PermissionGroup {
  readonly source: string;
  readonly name: string;
  readonly permissions: readonly { readonly code: string; readonly label: string; readonly description: string }[];
}

export type MenuItemKind = 'page' | 'plugin' | 'url';

export interface AdminMenuItem {
  readonly id: string;
  readonly position: MenuPosition;
  readonly label: string;
  readonly kind: MenuItemKind;
  readonly target: string;
  readonly icon: string | null;
  readonly permission: string | null;
  readonly enabled: boolean;
  readonly source: string;
  readonly order: number;
}

export interface MenuItemInput {
  readonly position: MenuPosition;
  readonly label: string;
  readonly kind: MenuItemKind;
  readonly target: string;
  readonly icon: string | null;
  readonly permission: string | null;
  readonly enabled: boolean;
}

export interface MenuConfig {
  readonly items: readonly AdminMenuItem[];
  readonly options: {
    readonly pages: readonly { readonly target: string; readonly label: string }[];
    readonly pluginPages: readonly { readonly target: string; readonly label: string }[];
    readonly icons: readonly string[];
    readonly permissions: readonly { readonly code: string; readonly label: string }[];
  };
}

/** API d'administration du cœur. Chaque appel est protégé côté Symfony par un droit nommé. */
@Injectable({ providedIn: 'root' })
export class AdminApiService {
  private readonly http = inject(HttpClient);

  settings(): Observable<SiteSettings> {
    return this.http.get<SiteSettings>('/api/admin/settings');
  }

  saveSettings(input: Pick<SiteSettings, 'siteName' | 'defaultTheme' | 'availableThemes'>): Observable<SiteSettings> {
    return this.http.put<SiteSettings>('/api/admin/settings', input);
  }

  smtp(): Observable<SmtpSettings> {
    return this.http.get<SmtpSettings>('/api/admin/smtp');
  }

  saveSmtp(input: SmtpSettingsInput): Observable<SmtpSettings> {
    return this.http.put<SmtpSettings>('/api/admin/smtp', input);
  }

  testSmtp(to: string): Observable<{ sent: boolean }> {
    return this.http.post<{ sent: boolean }>('/api/admin/smtp/test', { to });
  }

  users(q: string, page: number, size: number): Observable<{ items: AdminUser[]; total: number; page: number }> {
    return this.http.get<{ items: AdminUser[]; total: number; page: number }>('/api/admin/users', {
      params: new HttpParams().set('q', q).set('page', page).set('size', size),
    });
  }

  createUser(input: { email: string; displayName: string; password: string; roleIds: string[] }): Observable<AdminUser> {
    return this.http.post<AdminUser>('/api/admin/users', input);
  }

  updateUser(id: string, input: { displayName: string; enabled: boolean; roleIds: string[] }): Observable<AdminUser> {
    return this.http.put<AdminUser>(`/api/admin/users/${encodeURIComponent(id)}`, input);
  }

  setPassword(id: string, password: string): Observable<null> {
    return this.http.put<null>(`/api/admin/users/${encodeURIComponent(id)}/password`, { password });
  }

  deleteUser(id: string): Observable<null> {
    return this.http.delete<null>(`/api/admin/users/${encodeURIComponent(id)}`);
  }

  roles(): Observable<AdminRole[]> {
    return this.http.get<AdminRole[]>('/api/admin/roles');
  }

  permissions(): Observable<PermissionGroup[]> {
    return this.http.get<PermissionGroup[]>('/api/admin/permissions');
  }

  saveRole(id: string | null, input: { name: string; description: string; permissions: string[] }): Observable<AdminRole> {
    return id
      ? this.http.put<AdminRole>(`/api/admin/roles/${encodeURIComponent(id)}`, input)
      : this.http.post<AdminRole>('/api/admin/roles', input);
  }

  deleteRole(id: string): Observable<null> {
    return this.http.delete<null>(`/api/admin/roles/${encodeURIComponent(id)}`);
  }

  menus(): Observable<MenuConfig> {
    return this.http.get<MenuConfig>('/api/admin/menus');
  }

  saveMenuItem(id: string | null, input: MenuItemInput): Observable<AdminMenuItem> {
    return id
      ? this.http.put<AdminMenuItem>(`/api/admin/menus/${encodeURIComponent(id)}`, input)
      : this.http.post<AdminMenuItem>('/api/admin/menus', input);
  }

  deleteMenuItem(id: string): Observable<null> {
    return this.http.delete<null>(`/api/admin/menus/${encodeURIComponent(id)}`);
  }

  orderMenus(order: Record<MenuPosition, string[]>): Observable<MenuConfig> {
    return this.http.put<MenuConfig>('/api/admin/menus/order', order);
  }

  /** locale : '' = langue par défaut, null = inchangée. */
  savePreferences(input: { theme: string | null; displayName: string | null; locale?: string | null }): Observable<{ theme: string | null; displayName: string; locale: string | null }> {
    return this.http.put<{ theme: string | null; displayName: string; locale: string | null }>('/api/me/preferences', input);
  }
}

/** Message d'erreur d'une réponse API ({ error } ou violations de validation 422). */
export function apiError(error: unknown, i18n?: I18n): string {
  const body = (error as { error?: unknown } | null)?.error;
  if (body && typeof body === 'object') {
    if ('error' in body && typeof body.error === 'string') {
      return body.error;
    }
    if ('violations' in body && Array.isArray(body.violations)) {
      return body.violations
        .map((v: unknown) => (v && typeof v === 'object' && 'title' in v && typeof v.title === 'string' ? v.title : ''))
        .filter((t: string) => t !== '')
        .join(' ');
    }
  }
  const status = (error as { status?: unknown } | null)?.status;
  const message = typeof status === 'number' && status === 403 ? i18nKey('Vous n’avez pas le droit de faire cela.') : i18nKey('Erreur inattendue.');
  return i18n ? i18n.t(message) : message;
}
