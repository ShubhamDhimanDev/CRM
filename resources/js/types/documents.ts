import type { ItemStock } from './catalogue';
import type { TaxRate } from './platform';

/**
 * What quotes and invoices have in common. Amounts, quantities and
 * percentages are decimal strings; the browser shows them and never works
 * them out.
 */

export type DiscountType = 'percent' | 'amount';

export type DocumentLineTotals = {
    subtotal: string;
    discount: string;
    /** The promotion the discount comes from; quotes only. */
    promotion?: string | null;
    net: string;
    tax: string;
    total: string;
};

export type DocumentLine = DocumentLineTotals & {
    id: number;
    catalogueItemId: number | null;
    sku: string | null;
    description: string;
    quantity: string;
    unit: string | null;
    unitPrice: string;
    /** Only for users who may see cost prices. */
    costPrice?: string | null;
    discountType: DiscountType | null;
    discountValue: string | null;
    taxRateKey: string;
    taxName: string;
    taxPercent: string;
    /** On hand now; null when it is not counted. Unfinished quotes only. */
    stock?: ItemStock | null;
};

export type DocumentMargin = {
    cost: string;
    margin: string;
    /** Null while the document is worth nothing. */
    percent: string | null;
    linesWithoutCost: number;
};

export type DocumentTotals = {
    subtotal: string;
    discountTotal: string;
    /** The promotion on the whole quote; quotes only. */
    promotion?: string | null;
    netTotal: string;
    taxTotal: string;
    total: string;
    taxes: { name: string; percent: string; net: string; tax: string }[];
    /** Only for users who may see cost prices. */
    margin?: DocumentMargin;
};

/** What became of the last email with the document. */
export type DocumentEmail = {
    status: 'queued' | 'sent' | 'failed' | 'skipped';
    address: string | null;
    error: string | null;
    /** Null while no email service reported it. */
    deliveredAt: string | null;
    createdAt: string | null;
};

/** The tax rates a line can take, and what the tax is called. */
export type DocumentTaxChoices = {
    label: string;
    defaultRateKey: string;
    rates: TaxRate[];
};

/** The answer to a `calculate` request; its lines are in the order sent. */
export type DocumentPreview = {
    lines: DocumentLineTotals[];
    totals: DocumentTotals;
};

/** How a customer reaches the business. */
export type BusinessContact = { phone: string | null; email: string | null };

export type LabelledText = { label: string; value: string };

/** What a quote and an invoice share on the customer's page, as printed. */
export type CustomerDocument = {
    lines: CustomerDocumentLine[];
    totals: {
        subtotal: string;
        discount: string | null;
        /** The name of the promotion on the whole document. */
        promotion: string | null;
        /** Without tax; only when it differs from the subtotal. */
        net: string | null;
        total: string;
    };
    taxes: { label: string; amount: string }[];
    pricesIncludeTax: boolean;
};

export type CustomerDocumentLine = {
    description: string;
    sku: string | null;
    /** With its unit. */
    quantity: string;
    unitPrice: string;
    tax: string;
    amount: string;
    discount: string | null;
    /** The name of the promotion the discount comes from. */
    promotion: string | null;
};
