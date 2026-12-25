import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    index,
    show,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import exportDeals from '@/actions/App/Modules/Pipelines/Http/Controllers/DealExportController';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ExportButton } from '@/components/data-table/export-button';
import { ListCell } from '@/components/data-table/list-cell';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import { ImportButton } from '@/components/imports/import-button';
import { NewDealButton } from '@/components/pipelines/deals/new-deal-button';
import type { DealsIndexPageProps, ListRow } from '@/types';

/** The title links to the deal page. */
const renderers: CellRenderers<ListRow> = {
    title: (row) => (
        <Link
            href={show(row.id)}
            className="font-medium underline-offset-4 hover:underline"
        >
            <ListCell type="text" value={row.cells.title} />
        </Link>
    ),
};

export default function DealsIndex({
    customFieldLayout,
    pipelines,
    labels,
    can,
    importer,
    ...list
}: DealsIndexPageProps) {
    const plural = labels.plural.toLowerCase();

    setLayoutProps({
        breadcrumbs: [{ title: labels.plural, href: index() }],
    });

    return (
        <>
            <Head title={labels.plural} />
            <div className="w-full space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={labels.plural}
                        description={`The ${plural} you can see. Closed ones are left out until you change the filters.`}
                    />
                    <div className="flex flex-wrap gap-2">
                        {importer && <ImportButton importer={importer} />}
                        {can.create && (
                            <NewDealButton
                                pipelines={pipelines}
                                customFieldLayout={customFieldLayout}
                                labels={labels}
                            />
                        )}
                    </div>
                </div>

                <ListView
                    {...list}
                    url={index.url()}
                    recordsLabel={plural}
                    renderers={renderers}
                    actions={
                        can.export && <ExportButton url={exportDeals.url()} />
                    }
                />
            </div>
        </>
    );
}
