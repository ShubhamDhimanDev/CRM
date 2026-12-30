import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { ListCell } from '@/components/data-table/list-cell';
import InputError from '@/components/input-error';
import { OptionChecklist } from '@/components/option-checklist';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, errorWithin } from '@/lib/form-errors';
import type {
    ConversionOverview,
    ConversionSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<ConversionSettingsValues> & {
    overview: ConversionOverview;
};

/** Whether Meta hears what became of its leads (DES-0036, #10). */
export default function ConversionSettings({
    section,
    values,
    overview,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        enabled: values.enabled,
        qualified_stage_ids: values.qualified_stage_ids.map(String),
    });
    const stagesError = errorWithin(form.errors, 'qualified_stage_ids');
    const isConnected = overview.platforms.length > 0;
    const hasPipelines =
        new Set(overview.stages.map(({ pipeline }) => pipeline)).size > 1;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            qualified_stage_ids: data.qualified_stage_ids.map(Number),
        }));
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <WhatIsSent />

            <form onSubmit={submit} className="space-y-6">
                <div className="grid gap-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            {...controlProps('enabled', form.errors.enabled)}
                            checked={form.data.enabled}
                            onCheckedChange={(checked) =>
                                form.setData('enabled', checked)
                            }
                        />
                        <Label htmlFor="enabled">
                            Send these customer details to Meta
                        </Label>
                    </div>
                    <p
                        id="enabled-description"
                        className="text-sm text-muted-foreground"
                    >
                        Off until you switch it on. Only what happens after that
                        is sent.{' '}
                        {isConnected
                            ? 'Your Meta dataset is connected.'
                            : 'Your Meta dataset is not connected, so nothing is sent yet.'}
                    </p>
                    <InputError
                        id="enabled-error"
                        message={form.errors.enabled}
                    />
                    {!isConnected && overview.connectUrl && (
                        <div>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={overview.connectUrl}>
                                    Go to the connections
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                <div className="grid gap-2">
                    <p className="text-sm font-medium">
                        Stages that count as qualified
                    </p>
                    <p
                        id="stages-description"
                        className="text-sm text-muted-foreground"
                    >
                        Meta is told when a deal reaches one of them for the
                        first time. Choose none to report only new and won
                        deals.
                    </p>
                    <OptionChecklist
                        label="stages"
                        options={overview.stages.map(
                            ({ value, label, pipeline }) => ({
                                value: String(value),
                                label: hasPipelines
                                    ? `${label} (${pipeline})`
                                    : label,
                            }),
                        )}
                        value={form.data.qualified_stage_ids}
                        onChange={(stages) =>
                            form.setData('qualified_stage_ids', stages)
                        }
                        error={stagesError}
                        describedBy="stages-description stages-error"
                    />
                    <InputError id="stages-error" message={stagesError} />
                </div>

                <SettingsFormFooter processing={form.processing} />
            </form>

            <RecentEvents events={overview.recent} />
        </>
    );
}

function WhatIsSent() {
    return (
        <section
            aria-labelledby="what-is-sent"
            className="space-y-3 panel p-5 text-sm md:p-6"
        >
            <h3 id="what-is-sent" className="text-base font-medium">
                What Meta gets
            </h3>
            <p>
                Only about customers who came from one of your ads on Facebook,
                Instagram or WhatsApp. Meta uses it to show your ads to people
                like them, and matches it with its own users.
            </p>
            <ul className="list-disc space-y-1 pl-5">
                <li>
                    That they became a lead, that they reached a stage you
                    choose below, and that the deal was won, each with the time.
                </li>
                <li>
                    Their email address and phone number, hashed. A hash cannot
                    be read, but Meta can tell which of its users it belongs to.
                    These two are not sent for WhatsApp ads.
                </li>
                <li>Meta&apos;s own number of the lead or of the ad click.</li>
                <li>For a won deal, its value and currency.</li>
            </ul>
            <p>
                Never sent: names, addresses, messages, notes, or what they
                bought.
            </p>
            <p className="font-medium">
                This is personal data you share with another company. Say so in
                your privacy policy, and check whether the law where you work
                asks for the customer&apos;s consent.
            </p>
        </section>
    );
}

function RecentEvents({ events }: { events: ConversionOverview['recent'] }) {
    if (events.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="recent-events" className="space-y-3">
            <h3 id="recent-events" className="text-base font-medium">
                Last events
            </h3>
            <ul className="divide-y panel text-sm">
                {events.map((event) => (
                    <li key={event.id} className="space-y-1 px-4 py-3">
                        <p className="flex flex-wrap items-center gap-2">
                            <span className="font-medium">{event.event}</span>
                            <Badge
                                variant={
                                    event.status === 'failed'
                                        ? 'destructive'
                                        : 'outline'
                                }
                            >
                                {event.statusLabel}
                            </Badge>
                            {event.deal && (
                                <Link
                                    href={event.deal.url}
                                    className="break-words underline underline-offset-4"
                                >
                                    {event.deal.title}
                                </Link>
                            )}
                        </p>
                        <p className="text-muted-foreground">
                            <ListCell type="date" value={event.occurredAt} />
                            {event.error && ` ${event.error}`}
                        </p>
                    </li>
                ))}
            </ul>
        </section>
    );
}
