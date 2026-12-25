import type { RecordPanel } from './contacts';
import type {
    BusinessContact,
    CustomerDocument,
    DiscountType,
    DocumentEmail,
    DocumentLine,
    DocumentTaxChoices,
    DocumentTotals,
    LabelledText,
} from './documents';
import type { ListPageProps } from './lists';
import type { TimelineEntry } from './timeline';

/** Invoices (DES-0011). An unpaid invoice after its due date is `overdue`. */
export type InvoiceState =
    | 'draft'
    | 'issued'
    | 'sent'
    | 'viewed'
    | 'partially_paid'
    | 'overdue'
    | 'paid'
    | 'void'
    | 'discarded';

export type InvoiceDetails = {
    id: number;
    /** Null for a draft; it gets its number when it is issued. */
    number: string | null;
    status: InvoiceState;
    statusLabel: string;
    /** A draft the CRM made that someone has to check. */
    needsReview: boolean;
    deal: { id: number; title: string; canView: boolean };
    contact: {
        id: number;
        displayName: string;
        email: string | null;
        canView: boolean;
    };
    /** The accepted quote it was made from. */
    quote: { id: number; number: string; canView: boolean } | null;
    owner: string | null;
    team: string | null;
    /** The currency the invoice was made with. */
    currency: string;
    pricesIncludeTax: boolean;
    notes: string | null;
    discountType: DiscountType | null;
    discountValue: string | null;
    issueDate: string | null;
    dueDate: string | null;
    createdAt: string | null;
    createdBy: string | null;
    /** The CRM made it when the deal was won. */
    isAutomatic: boolean;
    issuedBy: string | null;
    sentAt: string | null;
    viewedAt: string | null;
    paidAt: string | null;
    voidedAt: string | null;
    voidedBy: string | null;
    voidReason: string | null;
    /** Null while no email was made. */
    email: DocumentEmail | null;
    hasPdf: boolean;
    lines: DocumentLine[];
    totals: DocumentTotals;
    amountPaid: string;
    /** Below zero when more was paid than is due. */
    balanceDue: string;
};

/** What the user may do with the invoice as it is now. */
export type InvoiceAbilities = {
    /** Edit and discard the draft. */
    update: boolean;
    issue: boolean;
    send: boolean;
    void: boolean;
};

export type InvoicesIndexPageProps = ListPageProps & {
    can: { export: boolean };
};

export type InvoiceShowPageProps = {
    invoice: InvoiceDetails;
    /** What other modules add, such as the payments. */
    panels: RecordPanel[];
    /** Newest first. */
    history: TimelineEntry[];
    /** What the tax is called, such as "GST". */
    taxLabel: string;
    can: InvoiceAbilities;
};

export type InvoiceEditPageProps = {
    invoice: InvoiceDetails;
    tax: DocumentTaxChoices;
    can: InvoiceAbilities & { searchCatalogue: boolean; viewCost: boolean };
};

/** An invoice as its customer sees it; amounts and dates are written out. */
export type CustomerInvoice = CustomerDocument & {
    number: string;
    title: string | null;
    customerName: string | null;
    currency: string;
    isPaid: boolean;
    isOverdue: boolean;
    dueDate: string | null;
    amountPaid: string | null;
    /** Never below zero. */
    balanceDue: string;
    overpaid: string | null;
    dates: LabelledText[];
    details: LabelledText[];
    notes: string | null;
    terms: string | null;
    bankDetails: LabelledText[];
    invoiceFooter: string | null;
};

/** A way to pay online now. */
export type OnlinePaymentOption = {
    gateway: string;
    label: string;
    /** Decimal strings, for the text box. */
    minimum: string;
    maximum: string;
    minimumText: string;
    maximumText: string;
    allowsPart: boolean;
};

export type CustomerPayments = {
    received: { date: string; method: string; amount: string }[];
    refunds: { date: string; amount: string }[];
    /** Everything paid was given back. */
    isRefunded: boolean;
    /** Paid, but the money takes days. */
    processing: string | null;
    /** The payment the customer comes back from. */
    checkout: {
        state: 'confirming' | 'processing' | 'received' | 'failed';
        amount: string;
    } | null;
    options: OnlinePaymentOption[];
};

export type PublicInvoicePageProps = {
    token: string;
    invoice: CustomerInvoice;
    /** Null while payments are switched off. */
    payments: CustomerPayments | null;
    contact: BusinessContact;
    /** Someone of the business looks at the page and cannot pay. */
    isStaff: boolean;
};

export type InvoicingSettingsValues = {
    trigger: string;
    auto_mode: string;
};

export type OnlinePaymentSettingsValues = {
    allow_partial: boolean;
    /** Null for the smallest amount the payment provider accepts. */
    minimum_partial_amount: string | null;
};
