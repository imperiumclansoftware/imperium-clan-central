import { Pipe, PipeTransform, inject } from '@angular/core';
import { DateStyle, I18N_DOMAIN, I18n } from './i18n';

/**
 * `{{ 'Se connecter' | t }}`, `{{ 'Version {v}' | t: { v: version } }}`.
 * Impur : relu à chaque changement de langue (lecture de signaux).
 */
@Pipe({ name: 't', pure: false })
export class TranslatePipe implements PipeTransform {
  private readonly i18n = inject(I18n);
  private readonly domain = inject(I18N_DOMAIN, { optional: true }) ?? 'core';

  transform(source: string | null | undefined, params?: Readonly<Record<string, string | number>>, domain?: string): string {
    return source ? this.i18n.t(source, params, domain ?? this.domain) : '';
  }
}

/** `{{ value | iccDate: 'short' }}` — date et heure au format de la langue active. */
@Pipe({ name: 'iccDate', pure: false })
export class IccDatePipe implements PipeTransform {
  private readonly i18n = inject(I18n);

  transform(value: string | number | Date | null | undefined, style: DateStyle = 'medium'): string {
    return this.i18n.date(value, style);
  }
}

/** `{{ 12.5 | iccCurrency }}` (monnaie du site) ou `{{ 12.5 | iccCurrency: 'USD' }}`. */
@Pipe({ name: 'iccCurrency', pure: false })
export class IccCurrencyPipe implements PipeTransform {
  private readonly i18n = inject(I18n);

  transform(value: number | null | undefined, currency?: string): string {
    return this.i18n.currencyAmount(value, currency);
  }
}

/** `{{ 1234.5 | iccNumber }}` — nombre au format de la langue active. */
@Pipe({ name: 'iccNumber', pure: false })
export class IccNumberPipe implements PipeTransform {
  private readonly i18n = inject(I18n);

  transform(value: number | null | undefined, options?: Intl.NumberFormatOptions): string {
    return this.i18n.number(value, options);
  }
}
