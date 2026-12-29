import { Link } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { show } from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceController';
import { InvoiceStateBadge } from '@/components/billing/invoice-state-badge';
import { ListCell } from '@/components/data-table/list-cell';
import { Money } from '@/components/money';
import { Detail } from '@/components/record-details';
import { dueText } from '@/lib/payment-terms';
import type { InvoiceState } from '@/types';

export type CompanyCreditPanelProps = {
    /** Over every unpaid invoice of the company, also those of colleagues. */
    credit: {
        dueDays: number;
        hasOwnDueDays: boolean;
        /** Null for no limit. */
        creditLimit: string | null;
        outstanding: string;
        overdue: string;
        /** What it may still owe; null without a limit. */
        available: string | null;
        isOverLimit: boolean;
    };
    /** On the company page only: those the user can see, first due first. */
    unpaid?: {
        invoices: {
            id: number;
            number: string | null;
            status: InvoiceState;
            statusLabel: string;
            balanceDue: string;
            currency: string;
            dueDate: string | null;
        }[];
        total: number;
    };
};

/** What a company owes and may still owe (Billing). */
export function CompanyCreditPanel({
    credit,
    unpaid,
}: CompanyCreditPanelProps) {
    return (
        <div className="@container space-y-4">
            {credit.isOverLimit && (
                <p className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                    <CircleAlert
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0"
                    />
                    This company owes more than its credit limit.
                </p>
            )}
            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                <Detail label="Owes now">
                    <Money amount={credit.outstanding} />
                </Detail>
                <Detail label="Of that overdue">
                    <Money amount={credit.overdue} />
                </Detail>
                {/* The company page has the terms next to this. */}
                {!unpaid && (
                    <Detail label="Invoices are due">
                        {dueText(credit.dueDays)}
                    </Detail>
                )}
                {!unpaid && credit.creditLimit !== null && (
                    <Detail label="Credit limit">
                        <Money amount={credit.creditLimit} />
                    </Detail>
                )}
                {credit.available !== null && (
                    <Detail label="Credit left">
                        <Money amount={credit.available} />
                    </Detail>
                )}
            </dl>
            {unpaid && unpaid.invoices.length > 0 && (
                <ul className="divide-y panel" aria-label="Unpaid invoices">
                    {unpaid.invoices.map((invoice) => (
                        <li
                            key={invoice.id}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2 text-sm"
                        >
                            <div className="min-w-0">
                                <Link
                                    href={show(invoice.id)}
                                    className="font-medium underline-offset-4 hover:underline"
                                >
                                    {invoice.number}
                                </Link>
                                {invoice.dueDate && (
                                    <p className="text-muted-foreground">
                                        Due on{' '}
                                        <ListCell
                                            type="date"
                                            value={invoice.dueDate}
                                        />
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Money
                                    amount={invoice.balanceDue}
                                    currency={invoice.currency}
                                />
                                <InvoiceStateBadge
                                    state={invoice.status}
                                    label={invoice.statusLabel}
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {unpaid && unpaid.total > unpaid.invoices.length && (
                <p className="text-sm text-muted-foreground">
                    Showing {unpaid.invoices.length} of {unpaid.total} unpaid
                    invoices.
                </p>
            )}
        </div>
    );
}
