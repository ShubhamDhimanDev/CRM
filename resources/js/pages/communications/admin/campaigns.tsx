import { Head, Link } from '@inertiajs/react';
import {
    create,
    index,
    show,
} from '@/actions/App/Modules/Communications/Http/Controllers/Admin/EmailCampaignController';
import { CursorPagination } from '@/components/cursor-pagination';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { campaignBadge } from '@/lib/campaigns';
import type { CampaignsPageProps } from '@/types';

/** One email to many customers (DES-0033, #56). */
export default function CampaignsAdmin({ campaigns }: CampaignsPageProps) {
    useAdminBreadcrumbs('Email campaigns', index());

    const addButton = (
        <Button asChild>
            <Link href={create()}>New campaign</Link>
        </Button>
    );

    return (
        <>
            <Head title="Email campaigns" />
            <div className="page-header">
                <Heading
                    variant="small"
                    title="Email campaigns"
                    description="One email to many customers. It only goes to those who agreed to marketing emails."
                />
                {campaigns.data.length > 0 && addButton}
            </div>
            {campaigns.data.length === 0 ? (
                <EmptyState
                    title="There are no campaigns"
                    description="Write one, for example with an offer for the season."
                >
                    {addButton}
                </EmptyState>
            ) : (
                <ul className="space-y-2">
                    {campaigns.data.map(
                        ({
                            id,
                            name,
                            subject,
                            status,
                            statusLabel,
                            results,
                        }) => (
                            <li key={id} className="space-y-1 panel p-3">
                                <p className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={show(id)}
                                        className="font-medium break-words underline-offset-4 hover:underline"
                                    >
                                        {name}
                                    </Link>
                                    <Badge variant={campaignBadge(status)}>
                                        {statusLabel}
                                    </Badge>
                                </p>
                                <p className="text-sm break-words text-muted-foreground">
                                    {subject}
                                    {results.sent > 0 &&
                                        ` · ${results.sent.toLocaleString()} sent, ${results.opened.toLocaleString()} opened, ${results.unsubscribed.toLocaleString()} unsubscribed`}
                                </p>
                            </li>
                        ),
                    )}
                </ul>
            )}
            <CursorPagination page={campaigns} label="Pages of campaigns" />
        </>
    );
}
