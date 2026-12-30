import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import {
    create,
    edit,
    index,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/LeadSourceController';
import Heading from '@/components/heading';
import { FormWebsite } from '@/components/leads/admin/form-website';
import { RefusedLeads } from '@/components/leads/admin/refused-leads';
import { SourceForm } from '@/components/leads/admin/source-form';
import { SourceSwitch } from '@/components/leads/admin/source-switch';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as adminIndex } from '@/routes/admin';
import type { BreadcrumbItem, LeadSourcePageProps } from '@/types';

const DESCRIPTIONS: Record<LeadSourcePageProps['type'], string> = {
    form: 'A form on a website that brings leads into the CRM.',
    ad_platform: 'Leads from the forms of an ad platform.',
    chat: 'Customers who write in a messaging app. While this source is off, their chats still arrive, but do not become leads.',
    manual: 'Leads people enter by hand. This source is always on.',
    import: 'Leads from imported files. This source is always on.',
    phone: 'Calls to the business number that nobody answered, and SMS from people the CRM does not know. Needs a connected phone service.',
};

/** Adds a website form, or changes a lead source (DES-0007 K18). */
export default function LeadSourceAdmin({
    website,
    refusedLeads,
    ...props
}: LeadSourcePageProps) {
    const { source, type } = props;
    const title = source?.name ?? 'Add a website form';

    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Admin', href: adminIndex() },
            { title: 'Lead sources', href: index() },
            { title, href: source ? edit(source.id) : create() },
        ],
    });

    return (
        <>
            <Head title={title} />
            <div className="space-y-4">
                <Button variant="ghost" size="sm" className="-ml-3" asChild>
                    <Link href={index()}>
                        <ArrowLeft aria-hidden="true" />
                        All lead sources
                    </Link>
                </Button>
                <div className="page-header">
                    <Heading
                        variant="small"
                        title={title}
                        description={DESCRIPTIONS[type]}
                    />
                    {source?.isArchived && (
                        <Badge variant="secondary">Archived</Badge>
                    )}
                    {source &&
                        !source.isArchived &&
                        (type === 'ad_platform' ||
                            type === 'chat' ||
                            type === 'phone') && (
                            <SourceSwitch source={source} />
                        )}
                </div>
            </div>

            {source && website && !source.isArchived && (
                <FormWebsite source={source} website={website} />
            )}

            {source && refusedLeads > 0 && !source.isArchived && (
                <RefusedLeads source={source} count={refusedLeads} />
            )}

            <SourceForm key={source?.id ?? 'new'} {...props} />
        </>
    );
}
