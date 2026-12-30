import { ChevronRight, MapPin } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    openInvoice,
    openQuote,
} from '@/actions/App/Modules/Portal/Http/Controllers/PortalController';
import { OnTheWayNote } from '@/components/scheduling/on-the-way-note';
import { Badge } from '@/components/ui/badge';
import type { PortalBooking, PortalInvoice, PortalQuote } from '@/types';

type BadgeVariant = 'default' | 'secondary' | 'destructive' | 'outline';

type State = { label: string; variant: BadgeVariant };

const QUOTE_STATES: Record<PortalQuote['state'], State> = {
    sent: { label: 'Waiting for you', variant: 'default' },
    expired: { label: 'Expired', variant: 'outline' },
    accepted: { label: 'Accepted', variant: 'secondary' },
};

const INVOICE_STATES: Record<PortalInvoice['state'], State> = {
    unpaid: { label: 'To pay', variant: 'default' },
    partially_paid: { label: 'Partly paid', variant: 'default' },
    overdue: { label: 'Overdue', variant: 'destructive' },
    paid: { label: 'Paid', variant: 'secondary' },
    credited: { label: 'Credited', variant: 'secondary' },
};

const BOOKING_STATES: Record<PortalBooking['status'], State> = {
    scheduled: { label: 'Booked', variant: 'default' },
    completed: { label: 'Done', variant: 'secondary' },
    cancelled: { label: 'Cancelled', variant: 'outline' },
};

/**
 * A quote or invoice, as a link to the page its email links to. A plain link,
 * so that opening it counts as a view by the customer.
 */
function DocumentRow({
    href,
    name,
    title,
    dates,
    amount,
    amountNote,
    state,
}: {
    href: string;
    name: string;
    title: string | null;
    dates: (string | null)[];
    amount: string;
    amountNote: string | null;
    state: State;
}) {
    return (
        <li>
            <a
                href={href}
                className="flex items-center gap-3 rounded-[inherit] p-4 text-sm transition-colors outline-none hover:bg-accent/50 focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                <span className="min-w-0 flex-1 space-y-1">
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{name}</span>
                        <Badge variant={state.variant}>{state.label}</Badge>
                    </span>
                    {title && (
                        <span className="block break-words">{title}</span>
                    )}
                    <span className="block text-muted-foreground">
                        {dates.filter(Boolean).join(' · ')}
                    </span>
                </span>
                <span className="shrink-0 text-right tabular-nums">
                    <span className="block font-medium">{amount}</span>
                    {amountNote && (
                        <span className="block text-muted-foreground">
                            {amountNote}
                        </span>
                    )}
                </span>
                <ChevronRight
                    aria-hidden
                    className="size-4 shrink-0 text-muted-foreground"
                />
            </a>
        </li>
    );
}

function Rows({ children }: { children: ReactNode }) {
    return <ul className="divide-y panel">{children}</ul>;
}

export function PortalQuotes({ quotes }: { quotes: PortalQuote[] }) {
    return (
        <Rows>
            {quotes.map((quote) => (
                <DocumentRow
                    key={quote.id}
                    href={openQuote.url(quote.id)}
                    name={`Quote ${quote.number}`}
                    title={quote.title}
                    dates={[
                        quote.date,
                        quote.state !== 'accepted' && quote.validUntil
                            ? `Valid until ${quote.validUntil}`
                            : null,
                    ]}
                    amount={quote.total}
                    amountNote={null}
                    state={QUOTE_STATES[quote.state]}
                />
            ))}
        </Rows>
    );
}

export function PortalInvoices({ invoices }: { invoices: PortalInvoice[] }) {
    return (
        <Rows>
            {invoices.map((invoice) => (
                <DocumentRow
                    key={invoice.id}
                    href={openInvoice.url(invoice.id)}
                    name={`Invoice ${invoice.number}`}
                    title={invoice.title}
                    dates={[
                        invoice.date,
                        invoice.balanceDue && invoice.dueDate
                            ? `Due ${invoice.dueDate}`
                            : null,
                    ]}
                    amount={invoice.balanceDue ?? invoice.total}
                    amountNote={
                        invoice.balanceDue &&
                        invoice.balanceDue !== invoice.total
                            ? `of ${invoice.total}`
                            : null
                    }
                    state={INVOICE_STATES[invoice.state]}
                />
            ))}
        </Rows>
    );
}

export function PortalBookings({ bookings }: { bookings: PortalBooking[] }) {
    return (
        <Rows>
            {bookings.map((booking) => {
                const state = BOOKING_STATES[booking.status];

                return (
                    <li key={booking.id} className="space-y-1 p-4 text-sm">
                        <p className="flex flex-wrap items-center gap-2">
                            <span className="font-medium">
                                {booking.day}, {booking.window}
                            </span>
                            <Badge variant={state.variant}>{state.label}</Badge>
                        </p>
                        {booking.address && (
                            <p className="flex gap-2">
                                <MapPin
                                    aria-hidden
                                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                />
                                <span className="min-w-0 break-words">
                                    {booking.address}
                                </span>
                            </p>
                        )}
                        {booking.status !== 'cancelled' && (
                            <p className="text-muted-foreground">
                                With {booking.technician}
                            </p>
                        )}
                        {booking.onTheWay && (
                            <OnTheWayNote onTheWay={booking.onTheWay} />
                        )}
                    </li>
                );
            })}
        </Rows>
    );
}
