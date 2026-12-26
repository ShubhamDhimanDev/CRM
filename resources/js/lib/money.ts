import type { InstallCurrency } from '@/types';

/** Creating a formatter is slow, and a board shows many amounts. */
const formatters = new Map<string, Intl.NumberFormat>();

function formatterFor(currency: InstallCurrency | null): Intl.NumberFormat {
    const key = currency
        ? `${currency.locale}:${currency.code}:${currency.minorUnits}`
        : '';
    const known = formatters.get(key);

    if (known) {
        return known;
    }

    const digits = currency?.minorUnits ?? 2;
    const formatter = new Intl.NumberFormat(currency?.locale, {
        ...(currency && { style: 'currency', currency: currency.code }),
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });

    formatters.set(key, formatter);

    return formatter;
}

const currencies = new Map<string, InstallCurrency>();

/**
 * The currency a document was made with, which stays when the install's
 * currency is changed. It is written the way the install writes amounts.
 */
export function documentCurrency(
    code: string,
    install: InstallCurrency | null,
): InstallCurrency {
    if (install?.code === code) {
        return install;
    }

    const locale = install?.locale ?? 'en';
    const key = `${locale}:${code}`;
    const known = currencies.get(key);

    if (known) {
        return known;
    }

    const { maximumFractionDigits } = new Intl.NumberFormat(locale, {
        style: 'currency',
        currency: code,
    }).resolvedOptions();
    const currency = { code, locale, minorUnits: maximumFractionDigits ?? 2 };

    currencies.set(key, currency);

    return currency;
}

/**
 * An amount the server sent as a decimal string, for display only: the
 * browser never works out totals. In JSX use `<Money>`.
 */
export function formatMoney(
    amount: string,
    currency: InstallCurrency | null,
): string {
    return formatterFor(currency).format(Number(amount));
}

const compactFormatters = new Map<string, Intl.NumberFormat>();

/** An amount for a narrow place, rounded: "$12.9K". Give the full one nearby. */
export function formatCompactMoney(
    amount: string,
    currency: InstallCurrency | null,
): string {
    const key = currency ? `${currency.locale}:${currency.code}` : '';
    let formatter = compactFormatters.get(key);

    if (!formatter) {
        formatter = new Intl.NumberFormat(currency?.locale, {
            ...(currency && { style: 'currency', currency: currency.code }),
            notation: 'compact',
            minimumFractionDigits: 0,
            maximumFractionDigits: 1,
        });
        compactFormatters.set(key, formatter);
    }

    return formatter.format(Number(amount));
}

/** A stored quantity or percentage without its last zeros: "12.5000" as "12.5". */
export function shortDecimal(value: string): string {
    return value.includes('.') ? value.replace(/\.?0+$/, '') : value;
}

/** A stored amount for a text box: "1250.5000" as "1250.50", "900.0000" as "900". */
export function editableAmount(amount: string | null): string {
    if (amount === null) {
        return '';
    }

    const [whole, decimals = ''] = amount.split('.');
    const significant = decimals.replace(/0+$/, '');

    return significant === ''
        ? whole
        : `${whole}.${significant.padEnd(2, '0')}`;
}
