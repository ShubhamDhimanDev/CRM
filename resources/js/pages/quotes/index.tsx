import { Head, Link } from '@inertiajs/react';
import {
    index,
    show,
} from '@/actions/App/Modules/Quotes/Http/Controllers/QuoteController';
import exportQuotes from '@/actions/App/Modules/Quotes/Http/Controllers/QuoteExportController';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ExportButton } from '@/components/data-table/export-button';
import { ListCell } from '@/components/data-table/list-cell';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import { QuoteStateBadge } from '@/components/quotes/quote-state-badge';
import { isQuoteState } from '@/lib/quote-states';
import type { ListRow, QuotesIndexPageProps } from '@/types';

/** The number links to the quote page; expired quotes stand out. */
const renderers: CellRenderers<ListRow> = {
    number: (row) => (
        <Link
            href={show(row.id)}
            className="font-medium whitespace-nowrap underline-offset-4 hover:underline"
        >
            <ListCell type="text" value={row.cells.number} />
        </Link>
    ),
    status: ({ cells: { status } }) => {
        const state = Array.isArray(status) ? status.at(0)?.value : undefined;

        return isQuoteState(state) ? (
            <QuoteStateBadge state={state} />
        ) : (
            <ListCell type="select" value={status} />
        );
    },
};

export default function QuotesIndex({ can, ...list }: QuotesIndexPageProps) {
    return (
        <>
            <Head title="Quotes" />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <Heading
                    title="Quotes"
                    description="The quotes you can see. You write a new one on the page of its deal."
                />

                <ListView
                    {...list}
                    url={index.url()}
                    recordsLabel="quotes"
                    renderers={renderers}
                    actions={
                        can.export && <ExportButton url={exportQuotes.url()} />
                    }
                />
            </div>
        </>
    );
}

QuotesIndex.layout = {
    breadcrumbs: [{ title: 'Quotes', href: index() }],
};
