import { Head } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/SubmissionController';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { SubmissionsPageProps } from '@/types';

/**
 * The inbound log (DES-0007 "Leads", #7): everything that came in, what
 * became of it and why something was refused.
 */
export default function InboundLog(list: SubmissionsPageProps) {
    useAdminBreadcrumbs('Inbound log', index());

    return (
        <>
            <Head title="Inbound log" />
            <Heading
                variant="small"
                title="Inbound log"
                description="Everything that came in through forms and other sources, newest first, with what became of it."
            />
            <ListView {...list} url={index.url()} recordsLabel="submissions" />
        </>
    );
}
