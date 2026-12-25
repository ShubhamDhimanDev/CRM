import { Head, setLayoutProps } from '@inertiajs/react';
import {
    index,
    show,
} from '@/actions/App/Modules/Platform/Http/Controllers/ImportController';
import Heading from '@/components/heading';
import { ImportProgress } from '@/components/imports/import-progress';
import { ImportSetupForm } from '@/components/imports/import-setup-form';
import type { ImportShowPageProps } from '@/types';

/** One CSV import: first its columns and options, then its progress. */
export default function ImportShow({ run, setup }: ImportShowPageProps) {
    const title = `Import ${run.importer.toLowerCase()}`;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Imports', href: index() },
            { title: run.fileName, href: show(run.id) },
        ],
    });

    return (
        <>
            <Head title={title} />
            <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6">
                <Heading title={title} description={run.fileName} />
                {setup ? (
                    <ImportSetupForm run={run} setup={setup} />
                ) : (
                    <ImportProgress run={run} />
                )}
            </div>
        </>
    );
}
