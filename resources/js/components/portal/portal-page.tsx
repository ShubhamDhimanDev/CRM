import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    bookings,
    invoices,
    overview,
    quotes,
} from '@/actions/App/Modules/Portal/Http/Controllers/PortalController';
import { destroy } from '@/actions/App/Modules/Portal/Http/Controllers/PortalSignInController';
import { CustomerContact } from '@/components/documents/customer-document';
import { PillNav } from '@/components/pill-nav';
import { Button } from '@/components/ui/button';
import type { PortalPageProps } from '@/types';

type Props = PortalPageProps & {
    title: string;
    /** The address of this page. */
    current: string;
    children: ReactNode;
};

/** The frame of the pages of a signed-in customer. */
export function PortalPage({
    title,
    current,
    customer,
    sections,
    contact,
    children,
}: Props) {
    const items = [
        { title: 'Overview', href: overview.url(), isShown: true },
        {
            title: 'Bookings',
            href: bookings.url(),
            isShown: sections.includes('scheduling'),
        },
        {
            title: 'Invoices',
            href: invoices.url(),
            isShown: sections.includes('billing'),
        },
        {
            title: 'Quotes',
            href: quotes.url(),
            isShown: sections.includes('quotes'),
        },
    ].filter(({ isShown }) => isShown);

    return (
        <>
            <Head title={title} />

            <div className="space-y-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 space-y-1">
                        <h1 className="text-display text-4xl break-words">
                            {title}
                        </h1>
                        <p className="break-words text-muted-foreground">
                            {customer.name
                                ? `${customer.name} · ${customer.email}`
                                : customer.email}
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        onClick={() => router.visit(destroy())}
                    >
                        Sign out
                    </Button>
                </div>

                <PillNav label="Your account" items={items} current={current} />

                {children}

                <CustomerContact contact={contact} />
            </div>
        </>
    );
}
