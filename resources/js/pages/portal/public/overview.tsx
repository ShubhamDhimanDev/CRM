import type { ReactNode } from 'react';
import { overview } from '@/actions/App/Modules/Portal/Http/Controllers/PortalController';
import { EmptyState } from '@/components/empty-state';
import {
    PortalBookings,
    PortalInvoices,
    PortalQuotes,
} from '@/components/portal/portal-lists';
import { PortalPage } from '@/components/portal/portal-page';
import type { PortalOverviewPageProps } from '@/types';

function Section({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <section aria-labelledby={id} className="space-y-3">
            <h2 id={id} className="font-medium">
                {title}
            </h2>
            {children}
        </section>
    );
}

/** What needs the customer now; the rest is on the other pages. */
export default function PortalOverview({
    bookings,
    invoices,
    quotes,
    ...page
}: PortalOverviewPageProps) {
    const isEmpty = ![bookings, invoices, quotes].some((rows) => rows?.length);

    return (
        <PortalPage {...page} title="Your account" current={overview.url()}>
            {isEmpty && (
                <EmptyState
                    title="Nothing needs you right now"
                    description="No booking is coming up, and there is nothing to pay or answer."
                />
            )}
            {bookings && bookings.length > 0 && (
                <Section id="portal-bookings" title="Coming up">
                    <PortalBookings bookings={bookings} />
                    <p className="text-sm text-muted-foreground">
                        To change or cancel a booking, please contact us.
                    </p>
                </Section>
            )}
            {invoices && invoices.length > 0 && (
                <Section id="portal-invoices" title="To pay">
                    <PortalInvoices invoices={invoices} />
                </Section>
            )}
            {quotes && quotes.length > 0 && (
                <Section id="portal-quotes" title="Quotes waiting for you">
                    <PortalQuotes quotes={quotes} />
                </Section>
            )}
        </PortalPage>
    );
}
