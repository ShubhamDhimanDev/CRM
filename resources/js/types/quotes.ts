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

/**
 * Quotes (DES-0009 "Quotes"). Amounts, quantities and percentages are
 * decimal strings; the browser shows them and never works them out.
 */

/** A sent quote after its last valid day is `expired`. */
export type QuoteState =
    | 'draft'
    | 'sent'
    | 'expired'
    | 'accepted'
    | 'superseded'
    | 'cancelled';

export type QuoteReference = { id: number; number: string; status: QuoteState };

export type QuoteDetails = {
    id: number;
    number: string;
    title: string | null;
    status: QuoteState;
    /** Quotes of a closed deal cannot be sent or get a new version. */
    deal: { id: number; title: string; isOpen: boolean; canView: boolean };
    contact: {
        id: number;
        displayName: string;
        email: string | null;
        canView: boolean;
    };
    owner: { id: number; name: string } | null;
    team: { id: number; name: string } | null;
    /** The currency the quote was made with. */
    currency: string;
    pricesIncludeTax: boolean;
    intro: string | null;
    terms: string | null;
    discountType: DiscountType | null;
    discountValue: string | null;
    /** Whether saving looks for promotions. */
    appliesPromotions: boolean;
    issueDate: string | null;
    validUntil: string | null;
    createdAt: string | null;
    createdBy: string | null;
    sentAt: string | null;
    /** Null for a draft, and when no email could be made. */
    email: DocumentEmail | null;
    acceptedAt: string | null;
    acceptedName: string | null;
    supersededAt: string | null;
    cancelledAt: string | null;
    revisedFrom: QuoteReference | null;
    /** A draft always has one, made when it is opened. */
    hasPdf: boolean;
    lines: DocumentLine[];
    totals: DocumentTotals;
};

/** What the user may do with the quote as it is now. */
export type QuoteAbilities = {
    update: boolean;
    send: boolean;
    resend: boolean;
    revise: boolean;
    cancel: boolean;
};

export type QuoteEditPageProps = {
    quote: QuoteDetails;
    tax: DocumentTaxChoices;
    can: QuoteAbilities & { searchCatalogue: boolean; viewCost: boolean };
};

export type QuotesIndexPageProps = ListPageProps & {
    can: { export: boolean };
};

export type QuoteVersion = QuoteReference & {
    total: string;
    currency: string;
    createdAt: string | null;
    sentAt: string | null;
};

export type QuoteShowPageProps = {
    quote: QuoteDetails;
    /** The first one first, this quote included. */
    versions: QuoteVersion[];
    /** What the tax is called, such as "GST". */
    taxLabel: string;
    can: QuoteAbilities;
};

/**
 * A quote as its customer sees it behind the link. Every figure and date is
 * written by the server, the same as in the PDF.
 */
export type CustomerQuote = CustomerDocument & {
    number: string;
    title: string | null;
    customerName: string;
    state: QuoteState;
    validUntil: string | null;
    accepted: { name: string; at: string } | null;
    hasPdf: boolean;
    dates: LabelledText[];
    details: LabelledText[];
    intro: string | null;
    terms: string | null;
};

export type PublicQuotePageProps = {
    token: string;
    quote: CustomerQuote;
    contact: BusinessContact;
    /** Someone of the business looks at the page and cannot accept. */
    isStaff: boolean;
};

export type QuoteDefaultsValues = {
    valid_days: number;
    intro: string | null;
    terms: string | null;
};
