import { Head, Link, setLayoutProps, useForm, usePoll } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useEffect } from 'react';
import {
    copy,
    index,
    resume,
    show,
    stop as stopRoute,
} from '@/actions/App/Modules/Communications/Http/Controllers/Admin/EmailCampaignController';
import { AudienceCounts } from '@/components/communications/admin/campaign-audience';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { StatTile } from '@/components/reporting/stat-tile';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { campaignBadge, formatMoment } from '@/lib/campaigns';
import { describeFilter } from '@/lib/list-filters';
import { index as adminIndex } from '@/routes/admin';
import type { BreadcrumbItem, CampaignResultsPageProps } from '@/types';
import type { RouteDefinition } from '@/wayfinder';

const POLL_MS = 15_000;

/** When the campaign goes or went out, in words. */
function timing({
    campaign,
    timezone,
}: Pick<CampaignResultsPageProps, 'campaign' | 'timezone'>): string {
    const by = campaign.sentBy ? ` by ${campaign.sentBy}` : '';

    if (campaign.status === 'scheduled' && campaign.scheduledAt) {
        return `Goes out on ${formatMoment(campaign.scheduledAt, timezone)} (${timezone}), scheduled${by}.`;
    }

    const started = campaign.startedAt
        ? `Started on ${formatMoment(campaign.startedAt, timezone)}${by}`
        : `Sent${by}`;

    return campaign.finishedAt
        ? `${started}, finished on ${formatMoment(campaign.finishedAt, timezone)}.`
        : `${started}.`;
}

/** What became of a campaign, and the way to stop it (DES-0033, #56). */
export default function CampaignResultsAdmin({
    campaign,
    audience,
    preview,
    timezone,
    emailsPerHour,
}: CampaignResultsPageProps) {
    const form = useForm({});
    const { results, status } = campaign;
    const isSms = campaign.channel === 'sms';
    const isMoving = status === 'sending' || results.queued > 0;
    const { start, stop } = usePoll(
        POLL_MS,
        { only: ['campaign'] },
        { autoStart: false },
    );
    const error = Object.values<string | undefined>(form.errors)[0];

    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Admin', href: adminIndex() },
            { title: 'Campaigns', href: index() },
            { title: campaign.name, href: show(campaign.id) },
        ],
    });

    useEffect(() => {
        if (!isMoving) {
            return;
        }

        start();

        return stop;
    }, [isMoving, start, stop]);

    const act = (route: RouteDefinition<'post'>) => () =>
        form.submit(route, { preserveScroll: true });
    const share = (count: number) =>
        results.sent === 0
            ? undefined
            : `${Math.round((count / results.sent) * 100)}% of the sent ${isSms ? 'SMS' : 'emails'}`;

    return (
        <>
            <Head title={campaign.name} />
            <div className="space-y-4">
                <Button variant="ghost" size="sm" className="-ml-3" asChild>
                    <Link href={index()}>
                        <ArrowLeft aria-hidden="true" />
                        All campaigns
                    </Link>
                </Button>
                <div className="page-header">
                    <div className="space-y-2">
                        <Heading
                            variant="small"
                            title={campaign.name}
                            description={timing({ campaign, timezone })}
                        />
                        <Badge variant={campaignBadge(status)}>
                            {campaign.statusLabel}
                        </Badge>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {status === 'scheduled' && (
                            <Button
                                variant="outline"
                                onClick={act(stopRoute(campaign.id))}
                                disabled={form.processing}
                            >
                                Take back to change it
                            </Button>
                        )}
                        {status === 'sending' && (
                            <Button
                                variant="outline"
                                onClick={act(stopRoute(campaign.id))}
                                disabled={form.processing}
                            >
                                Pause
                            </Button>
                        )}
                        {status === 'paused' && (
                            <Button
                                onClick={act(resume(campaign.id))}
                                disabled={form.processing}
                            >
                                Go on sending
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            onClick={act(copy(campaign.id))}
                            disabled={form.processing}
                        >
                            Copy to a new draft
                        </Button>
                    </div>
                </div>
                <InputError role="alert" message={error} />
            </div>

            {status === 'paused' && (
                <Alert>
                    <AlertDescription>
                        {campaign.pauseReason ??
                            'Paused by your team. Those who got it already do not get it again.'}
                    </AlertDescription>
                </Alert>
            )}

            {status !== 'scheduled' && (
                <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatTile
                        label="Sent"
                        value={results.sent.toLocaleString()}
                    >
                        {results.queued > 0 &&
                            `${results.queued.toLocaleString()} waiting for the ${isSms ? 'SMS service' : 'mail server'}`}
                    </StatTile>
                    <StatTile
                        label={isSms ? 'Delivered' : 'Opened'}
                        value={(isSms
                            ? results.delivered
                            : results.opened
                        ).toLocaleString()}
                    >
                        {share(isSms ? results.delivered : results.opened)}
                    </StatTile>
                    {!isSms && results.delivered > 0 && (
                        <StatTile
                            label="Delivered"
                            value={results.delivered.toLocaleString()}
                        >
                            {share(results.delivered)}
                        </StatTile>
                    )}
                    <StatTile
                        label="Unsubscribed"
                        value={results.unsubscribed.toLocaleString()}
                    >
                        {results.complained > 0
                            ? `${results.complained.toLocaleString()} marked it as spam`
                            : share(results.unsubscribed)}
                    </StatTile>
                    <StatTile
                        label="Not delivered"
                        value={(
                            results.failed + results.skipped
                        ).toLocaleString()}
                    >
                        {results.bounced > 0 &&
                            `${results.bounced.toLocaleString()} came back`}
                    </StatTile>
                </dl>
            )}
            {status !== 'scheduled' && (
                <p className="text-sm text-muted-foreground">
                    {isSms
                        ? 'Delivered is what the phone companies report, which can take a while.'
                        : 'Opened is a hint, not proof: some mail apps load the hidden picture by themselves, and others never do.'}
                    {status === 'sending' &&
                        ` Up to ${emailsPerHour.toLocaleString()} ${isSms ? 'SMS go out every hour, between 9:00 and 20:00' : 'emails go out every hour'}.`}
                </p>
            )}

            {campaign.failures.length > 0 && (
                <section className="space-y-2">
                    <Heading variant="small" title="Why it did not arrive" />
                    <ul className="space-y-1 text-sm">
                        {campaign.failures.map(({ reason, count }) => (
                            <li key={reason}>
                                {count.toLocaleString()}: {reason}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <section className="space-y-2">
                <Heading variant="small" title="Who gets it" />
                {audience === null ? (
                    <p className="text-sm text-muted-foreground">
                        A filter of this campaign no longer works.
                    </p>
                ) : (
                    <>
                        <p className="text-sm">
                            {audience.active.length === 0
                                ? `All contacts who agreed to marketing ${isSms ? 'SMS' : 'emails'}.`
                                : audience.active
                                      .map((filter) =>
                                          describeFilter(
                                              audience.filters.find(
                                                  ({ key }) =>
                                                      key === filter.filter,
                                              ),
                                              filter,
                                          ),
                                      )
                                      .join(' · ')}
                        </p>
                        {status === 'scheduled' && (
                            <AudienceCounts
                                counts={audience.counts}
                                channel={campaign.channel}
                            />
                        )}
                    </>
                )}
            </section>

            {isSms && preview !== null && (
                <section className="space-y-4">
                    <Heading variant="small" title="SMS" />
                    <p className="panel p-3 text-sm break-words whitespace-pre-wrap">
                        {preview.text}
                    </p>
                </section>
            )}

            {preview?.html && (
                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title="Email"
                        description={preview.subject ?? undefined}
                    />
                    <iframe
                        title="The email with sample values"
                        srcDoc={preview.html}
                        sandbox=""
                        referrerPolicy="no-referrer"
                        className="h-[36rem] w-full overflow-hidden panel bg-white"
                    />
                </section>
            )}
        </>
    );
}
