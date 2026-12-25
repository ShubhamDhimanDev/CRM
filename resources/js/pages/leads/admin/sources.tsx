import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef } from 'react';
import {
    create,
    index,
    unarchive,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/LeadSourceController';
import { ArchivedRow } from '@/components/admin/archived-row';
import Heading from '@/components/heading';
import { FetchFormsButton } from '@/components/leads/admin/fetch-forms-button';
import { SourceRow } from '@/components/leads/admin/source-row';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { LeadSourcesPageProps } from '@/types';

/**
 * Where leads come from (DES-0007 K18): the website forms and the other
 * sources, with a switch each.
 */
export default function LeadSourcesAdmin({
    adPlatforms,
    sources,
}: LeadSourcesPageProps) {
    useAdminBreadcrumbs('Lead sources', index());

    const addLink = useRef<HTMLAnchorElement>(null);
    const active = sources.filter(({ isArchived }) => !isArchived);
    const archived = sources.filter(({ isArchived }) => isArchived);
    const focusAdd = () => addLink.current?.focus();

    return (
        <>
            <Head title="Lead sources" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Lead sources"
                    description="Website forms and the other ways leads come in. A source that is off takes no leads."
                />
                <div className="flex flex-wrap gap-2">
                    {adPlatforms.length > 0 && (
                        <FetchFormsButton platforms={adPlatforms} />
                    )}
                    <Button size="sm" asChild>
                        <Link ref={addLink} href={create()}>
                            <Plus aria-hidden="true" />
                            Add a website form
                        </Link>
                    </Button>
                </div>
            </div>

            <ul className="space-y-2" aria-label="Lead sources">
                {active.map((source) => (
                    <SourceRow
                        key={source.id}
                        source={source}
                        onArchived={focusAdd}
                    />
                ))}
            </ul>

            {archived.length > 0 && (
                <section
                    className="space-y-2"
                    aria-labelledby="archived-sources"
                >
                    <h3 id="archived-sources" className="text-sm font-medium">
                        Archived sources
                    </h3>
                    <ul className="space-y-2">
                        {archived.map((source) => (
                            <ArchivedRow
                                key={source.id}
                                label={source.name}
                                action={unarchive(source.id)}
                                onRestored={focusAdd}
                            />
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}
