import { Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import {
    edit,
    show,
    store,
} from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceController';
import { InvoiceStateBadge } from '@/components/billing/invoice-state-badge';
import { ListCell } from '@/components/data-table/list-cell';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { errorWithin } from '@/lib/form-errors';
import type { InvoiceState } from '@/types';

type DealInvoice = {
    id: number;
    number: string | null;
    status: InvoiceState;
    statusLabel: string;
    needsReview: boolean;
    total: string;
    balanceDue: string;
    currency: string;
    dueDate: string | null;
    canEdit: boolean;
};

export type DealInvoicesPanelProps = {
    dealId: number;
    /** Newest first. */
    invoices: DealInvoice[];
    /** All the deal's invoices the user can see; at most 20 are listed. */
    total: number;
    canCreate: boolean;
};

/** The invoices of a deal on the deal page (Billing). */
export function DealInvoicesPanel({
    dealId,
    invoices,
    total,
    canCreate,
}: DealInvoicesPanelProps) {
    const form = useForm({});

    return (
        <div className="space-y-3">
            {invoices.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No invoices for this deal.
                </p>
            ) : (
                <ul
                    className="divide-y rounded-md border"
                    aria-label="Invoices"
                >
                    {invoices.map((invoice) => (
                        <DealInvoiceRow key={invoice.id} invoice={invoice} />
                    ))}
                </ul>
            )}
            {total > invoices.length && (
                <p className="text-sm text-muted-foreground">
                    Showing {invoices.length} of {total} invoices.
                </p>
            )}
            {canCreate && (
                <Button
                    variant="outline"
                    size="sm"
                    disabled={form.processing}
                    onClick={() =>
                        form.submit(store(dealId), { preserveScroll: true })
                    }
                >
                    {form.processing ? (
                        <Spinner />
                    ) : (
                        <Plus aria-hidden="true" />
                    )}
                    New invoice
                </Button>
            )}
            <InputError
                role="alert"
                message={
                    errorWithin(form.errors, 'deal') ??
                    errorWithin(form.errors, 'currency')
                }
            />
        </div>
    );
}

function DealInvoiceRow({ invoice }: { invoice: DealInvoice }) {
    const { balanceDue, currency, dueDate, number, total } = invoice;
    const hasBalance = number !== null && Number(balanceDue) > 0;

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2 text-sm">
            <div className="min-w-0">
                <Link
                    href={show(invoice.id)}
                    className="font-medium underline-offset-4 hover:underline"
                >
                    {number ?? 'Draft'}
                </Link>
                {hasBalance && (
                    <p className="text-muted-foreground">
                        <Money amount={balanceDue} currency={currency} /> due
                        {dueDate && (
                            <>
                                {' on '}
                                <ListCell type="date" value={dueDate} />
                            </>
                        )}
                    </p>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <Money amount={total} currency={currency} />
                <InvoiceStateBadge
                    state={invoice.status}
                    label={invoice.statusLabel}
                    needsReview={invoice.needsReview}
                />
                {invoice.canEdit && (
                    <Button variant="ghost" size="sm" asChild>
                        <Link
                            href={edit(invoice.id)}
                            aria-label="Edit invoice draft"
                        >
                            Edit
                        </Link>
                    </Button>
                )}
            </div>
        </li>
    );
}
