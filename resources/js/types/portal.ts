import type { CursorPaginated } from './access';
import type { BusinessContact } from './documents';
import type { OnTheWay } from './scheduling';

/** The customer portal (DES-0031). */

export type PortalSection = 'quotes' | 'billing' | 'scheduling';

export type PortalPageProps = {
    customer: {
        /** Null when several contacts share the address. */
        name: string | null;
        email: string;
    };
    /** The modules that have a list here. */
    sections: PortalSection[];
    contact: BusinessContact;
};

export type PortalQuote = {
    id: number;
    number: string;
    title: string | null;
    date: string | null;
    validUntil: string | null;
    total: string;
    state: 'sent' | 'expired' | 'accepted';
};

export type PortalInvoice = {
    id: number;
    number: string | null;
    title: string | null;
    date: string | null;
    dueDate: string | null;
    total: string;
    /** Null when there is nothing to pay. */
    balanceDue: string | null;
    state: 'unpaid' | 'partially_paid' | 'overdue' | 'paid' | 'credited';
};

export type PortalBooking = {
    id: number;
    day: string;
    window: string;
    address: string | null;
    /** The first name. */
    technician: string;
    onTheWay: OnTheWay | null;
    status: 'scheduled' | 'completed' | 'cancelled';
};

/** Null for a module that is switched off. */
export type PortalOverviewPageProps = PortalPageProps & {
    bookings: PortalBooking[] | null;
    invoices: PortalInvoice[] | null;
    quotes: PortalQuote[] | null;
};

export type PortalQuotesPageProps = PortalPageProps & {
    quotes: CursorPaginated<PortalQuote>;
};

export type PortalInvoicesPageProps = PortalPageProps & {
    invoices: CursorPaginated<PortalInvoice>;
};

export type PortalBookingsPageProps = PortalPageProps & {
    bookings: CursorPaginated<PortalBooking>;
};
