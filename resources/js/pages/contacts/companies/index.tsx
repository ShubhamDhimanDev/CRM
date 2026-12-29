import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    show,
} from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyController';
import { CompanyFormDialog } from '@/components/contacts/company-form-dialog';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ListCell } from '@/components/data-table/list-cell';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import type { CompaniesIndexPageProps, ListRow } from '@/types';

/** The name links to the company page. */
const renderers: CellRenderers<ListRow> = {
    name: (row) => (
        <Link
            href={show(row.id)}
            className="font-medium underline-offset-4 hover:underline"
        >
            <ListCell type="text" value={row.cells.name} />
        </Link>
    ),
};

export default function CompaniesIndex({
    customFieldLayout,
    can,
    ...list
}: CompaniesIndexPageProps) {
    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Head title="Companies" />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <div className="page-header">
                    <Heading
                        title="Companies"
                        description="The businesses your contacts work for, with their payment terms."
                    />
                    {can.create && (
                        <Button
                            ref={addButton}
                            onClick={() => setIsAdding(true)}
                        >
                            <Plus aria-hidden="true" />
                            Add company
                        </Button>
                    )}
                </div>

                <ListView
                    {...list}
                    url={index.url()}
                    recordsLabel="companies"
                    renderers={renderers}
                    emptyAction={
                        can.create ? (
                            <Button size="sm" onClick={() => setIsAdding(true)}>
                                <Plus aria-hidden="true" />
                                Add company
                            </Button>
                        ) : undefined
                    }
                />
            </div>

            {isAdding && (
                <CompanyFormDialog
                    customFieldLayout={customFieldLayout}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}

CompaniesIndex.layout = {
    breadcrumbs: [{ title: 'Companies', href: index() }],
};
