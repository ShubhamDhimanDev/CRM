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
    | 'credited'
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
    /** Whom it is addressed to; for a draft, whom it would be addressed to. */
    company: { id: number; name: string; canView: boolean } | null;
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
    creditedTotal: string;
    refundedTotal: string;
    /** Refunded, but not credited: the customer still owes it. */
    uncreditedRefunds: string;
    /** Below zero what the customer has to get back. */
    balanceDue: string;
    /** In the order they were issued, with the void ones. */
    creditNotes: InvoiceCreditNote[];
};

/** A credit note on the page of its invoice (DES-0023). */
export type InvoiceCreditNote = {
    id: number;
    number: string;
    isVoid: boolean;
    reason: string;
    issueDate: string;
    issuedBy: string | null;
    taxTotal: string;
    total: string;
    voidedAt: string | null;
    voidedBy: string | null;
    voidReason: string | null;
    /** Null while no email was made. */
    email: DocumentEmail | null;
    can: { send: boolean; void: boolean };
};

/** What the user may do with the invoice as it is now. */
export type InvoiceAbilities = {
    /** Edit and discard the draft. */
    update: boolean;
    issue: boolean;
    send: boolean;
    void: boolean;
    /** Issue a credit note on it. */
    credit: boolean;
};

export type InvoicesIndexPageProps = ListPageProps & {
    can: { export: boolean };
};

export type CreditNotesIndexPageProps = ListPageProps & {
    can: { export: boolean };
};

/** The invoice in the form of a new credit note. */
export type CreditableInvoice = {
    id: number;
    number: string;
    customerName: string;
    currency: string;
    total: string;
    amountPaid: string;
    creditedTotal: string;
    balanceDue: string;
    lines: {
        id: number;
        sku: string | null;
        description: string;
        taxName: string;
        taxPercent: string;
        /** With tax, like what is left to credit. */
        total: string;
        left: string;
    }[];
};

/** What the server makes of the amounts in the credit note form. */
export type CreditNotePreview = {
    lines: { id: number; net: string; tax: string; total: string }[];
    netTotal: string;
    taxTotal: string;
    total: string;
    /** Of the invoice; below zero what the customer has to get back. */
    balanceAfter: string;
};

export type CreditNoteCreatePageProps = {
    invoice: CreditableInvoice;
    taxLabel: string;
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
    /** Credit notes took it back in full. */
    isCredited: boolean;
    isOverdue: boolean;
    dueDate: string | null;
    amountPaid: string | null;
    /** Never below zero. */
    balanceDue: string;
    credited: string | null;
    refunded: string | null;
    /** What the customer has to get back. */
    refundDue: string | null;
    creditNotes: {
        number: string;
        title: string;
        date: string | null;
        total: string;
        pdfUrl: string;
    }[];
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

/** A card reader staff may use, with the name they read. */
export type CardReader = { id: string; name: string };

export type CardReaderSettingsValues = { readers: CardReader[] };

export type OnlinePaymentSettingsValues = {
    allow_partial: boolean;
    /** Null for the smallest amount the payment provider accepts. */
    minimum_partial_amount: string | null;
};
