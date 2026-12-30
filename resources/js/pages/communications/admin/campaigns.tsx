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

/** One email or SMS to many customers (DES-0033, DES-0034, #56). */
export default function CampaignsAdmin({
    campaigns,
    canSendSms,
}: CampaignsPageProps) {
    useAdminBreadcrumbs('Campaigns', index());

    const addButtons = (
        <div className="flex flex-wrap gap-2">
            {canSendSms && (
                <Button variant="outline" asChild>
                    <Link href={create({ query: { channel: 'sms' } })}>
                        New SMS campaign
                    </Link>
                </Button>
            )}
            <Button asChild>
                <Link href={create()}>
                    {canSendSms ? 'New email campaign' : 'New campaign'}
                </Link>
            </Button>
        </div>
    );

    return (
        <>
            <Head title="Campaigns" />
            <div className="page-header">
                <Heading
                    variant="small"
                    title="Campaigns"
                    description="One email or SMS to many customers. It only goes to those who agreed to it."
                />
                {campaigns.data.length > 0 && addButtons}
            </div>
            {campaigns.data.length === 0 ? (
                <EmptyState
                    title="There are no campaigns"
                    description="Write one, for example with an offer for the season."
                >
                    {addButtons}
                </EmptyState>
            ) : (
                <ul className="space-y-2">
                    {campaigns.data.map(
                        ({
                            id,
                            name,
                            channel,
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
                                    {channel === 'sms' && (
                                        <Badge variant="outline">SMS</Badge>
                                    )}
                                </p>
                                <p className="text-sm break-words text-muted-foreground">
                                    {subject}
                                    {results.sent > 0 &&
                                        ` · ${results.sent.toLocaleString()} sent, ${channel === 'sms' ? `${results.delivered.toLocaleString()} delivered` : `${results.opened.toLocaleString()} opened`}, ${results.unsubscribed.toLocaleString()} unsubscribed`}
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
