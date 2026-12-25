import { Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import {
    edit,
    show,
    store,
} from '@/actions/App/Modules/Quotes/Http/Controllers/QuoteController';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { QuoteStateBadge } from '@/components/quotes/quote-state-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { errorWithin } from '@/lib/form-errors';
import type { QuoteState } from '@/types';

type DealQuote = {
    id: number;
    number: string;
    title: string | null;
    status: QuoteState;
    total: string;
    currency: string;
    canEdit: boolean;
};

export type DealQuotesPanelProps = {
    dealId: number;
    /** Newest first. */
    quotes: DealQuote[];
    /** All the deal's quotes the user can see; at most 20 are listed. */
    total: number;
    canCreate: boolean;
};

/** The quotes of a deal on the deal page (Quotes). */
export function DealQuotesPanel({
    dealId,
    quotes,
    total,
    canCreate,
}: DealQuotesPanelProps) {
    const form = useForm({});

    return (
        <div className="space-y-3">
            {quotes.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No quotes for this deal.
                </p>
            ) : (
                <ul className="divide-y rounded-md border" aria-label="Quotes">
                    {quotes.map((quote) => (
                        <li
                            key={quote.id}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2 text-sm"
                        >
                            <div className="min-w-0">
                                <Link
                                    href={show(quote.id)}
                                    className="font-medium underline-offset-4 hover:underline"
                                >
                                    {quote.number}
                                </Link>
                                {quote.title && (
                                    <p className="break-words text-muted-foreground">
                                        {quote.title}
                                    </p>
                                )}
                            </div>
                            <div className="flex items-center gap-2">
                                <Money
                                    amount={quote.total}
                                    currency={quote.currency}
                                />
                                <QuoteStateBadge state={quote.status} />
                                {quote.canEdit && (
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link
                                            href={edit(quote.id)}
                                            aria-label={`Edit ${quote.number}`}
                                        >
                                            Edit
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {total > quotes.length && (
                <p className="text-sm text-muted-foreground">
                    Showing {quotes.length} of {total} quotes.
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
                    New quote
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
