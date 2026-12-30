import type { ListOption } from './lists';

/** Accounting page props (DES-0035): the settings of the sync and its panel. */

export type AccountingSyncValues = {
    enabled: boolean;
    /** The organisation the choices were made for. */
    organisation_id: string | null;
    /** `Y-m-d` */
    sync_from: string | null;
    sales_account: string | null;
    payment_account: string | null;
    /** Payment method => account; an empty list from the server when none. */
    payment_accounts: Record<string, string>;
    /** Key of a tax rate => rate in the accounting system. */
    tax_rates: Record<string, string>;
};

export type AccountingTaxChoice = ListOption & { percent: string };

export type AccountingChoices = {
    salesAccounts: ListOption[];
    paymentAccounts: ListOption[];
    taxRates: AccountingTaxChoice[];
    /** Why the choices could not be read; null when they were. */
    error: string | null;
};

export type AccountingConnection = {
    /** The name of the product, such as Xero. */
    system: string;
    organisationId: string;
    organisation: string;
};

export type AccountingOverview = {
    synced: number;
    due: number;
    problems: number;
    /** The latest problems, not always all of them. */
    listed: {
        invoiceId: number;
        number: string | null;
        statusLabel: string;
        message: string | null;
    }[];
};

export type AccountingTaxRate = { key: string; name: string; percent: string };
