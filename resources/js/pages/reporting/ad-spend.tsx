import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import {
    exportMethod,
    index,
} from '@/actions/App/Modules/Reporting/Http/Controllers/AdSpendController';
import { show } from '@/actions/App/Modules/Reporting/Http/Controllers/ReportController';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ExportButton } from '@/components/data-table/export-button';
import { ListCell } from '@/components/data-table/list-cell';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import { ImportButton } from '@/components/imports/import-button';
import {
    AdSpendDialog,
    EditAdSpendDialog,
} from '@/components/reporting/ad-spend-dialog';
import { ReportNav } from '@/components/reporting/report-nav';
import { Button } from '@/components/ui/button';
import type { ListOption, ListPageProps, ListRow, ReportLink } from '@/types';

type Props = ListPageProps & {
    /** None for a user who may not open them. */
    reports: ReportLink[];
    channels: ListOption[];
    campaigns: string[];
    importer: string | null;
    canUpdate: boolean;
};

/** What was spent on ads, for the cost per lead in the source report. */
export default function AdSpend({
    reports,
    channels,
    campaigns,
    importer,
    canUpdate,
    ...list
}: Props) {
    const [dialog, setDialog] = useState<'add' | number | null>(null);
    const openedBy = useRef<HTMLElement | null>(null);
    const renderers = useMemo(
        (): CellRenderers<ListRow> | undefined =>
            canUpdate
                ? {
                      first_day: (row) => (
                          <button
                              type="button"
                              className="rounded-sm font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                              onClick={(event) => {
                                  openedBy.current = event.currentTarget;
                                  setDialog(Number(row.id));
                              }}
                          >
                              <span className="sr-only">Edit </span>
                              <ListCell
                                  type="date"
                                  value={row.cells.first_day}
                              />
                          </button>
                      ),
                  }
                : undefined,
        [canUpdate],
    );
    const addButton = (size?: 'sm') => (
        <Button
            size={size}
            onClick={(event) => {
                openedBy.current = event.currentTarget;
                setDialog('add');
            }}
        >
            <Plus aria-hidden="true" />
            Add ad spend
        </Button>
    );
    const dialogProps = {
        channels,
        campaigns,
        onClose: () => setDialog(null),
        onReturnFocus: () => openedBy.current?.focus(),
    };

    return (
        <>
            <Head title="Ad spend" />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <div className="page-header">
                    <Heading
                        title="Ad spend"
                        description="What you paid for ads. The source report works out the cost per lead and the return from it."
                    />
                    <div className="flex flex-wrap gap-2">
                        {importer && <ImportButton importer={importer} />}
                        {canUpdate && addButton()}
                    </div>
                </div>

                <ReportNav
                    reports={reports}
                    urlOf={(report) => show.url({ report })}
                    hasAdSpend
                    current={index.url()}
                />

                <ListView
                    {...list}
                    url={index.url()}
                    recordsLabel="ad spend entries"
                    renderers={renderers}
                    actions={<ExportButton url={exportMethod.url()} />}
                    emptyAction={canUpdate && addButton('sm')}
                />
            </div>

            {dialog === 'add' && <AdSpendDialog {...dialogProps} />}
            {typeof dialog === 'number' && (
                <EditAdSpendDialog id={dialog} {...dialogProps} />
            )}
        </>
    );
}

AdSpend.layout = {
    breadcrumbs: [
        { title: 'Reports', href: show() },
        { title: 'Ad spend', href: index() },
    ],
};
