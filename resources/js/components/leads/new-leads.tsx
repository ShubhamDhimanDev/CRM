import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { useState } from 'react';
import { show } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import { CardRow } from '@/components/card-row';
import { SectionHeader } from '@/components/dashboard/section-header';
import { ScoreBandBadge } from '@/components/leads/score-band-badge';
import { EmptyState } from '@/components/empty-state';
import { FilterPills } from '@/components/filter-pills';
import { Money } from '@/components/money';
import { PersonAvatar } from '@/components/person-avatar';
import { priorityLabels } from '@/components/pipelines/deals/deal-fields';
import { PriorityDots } from '@/components/pipelines/deals/priority-dots';
import { Badge } from '@/components/ui/badge';
import { timeSince } from '@/lib/time-since';
import type {
    DealPriority,
    NewLead,
    NewLeadsProps,
    SectionHeading,
} from '@/types';

const priorities: DealPriority[] = ['high', 'normal', 'low'];

/** The latest open deals as cards, to show by priority. */
export function NewLeads({
    heading,
    plural,
    total,
    url,
    leads,
}: NewLeadsProps & { heading: SectionHeading }) {
    const [priority, setPriority] = useState<DealPriority | 'all'>('all');
    const present = priorities.filter((option) =>
        leads.some((lead) => lead.priority === option),
    );
    // The chosen priority can go when the section is read again.
    const chosen =
        priority !== 'all' && present.includes(priority) ? priority : 'all';

    return (
        <>
            <SectionHeader
                heading={heading}
                count={
                    total > 0
                        ? {
                              value: total,
                              label: `open ${plural.toLowerCase()}`,
                              href: url,
                          }
                        : undefined
                }
            >
                {present.length > 1 && (
                    <FilterPills
                        label={`Show the latest ${leads.length} by priority`}
                        value={chosen}
                        onChange={setPriority}
                        options={[
                            { value: 'all', label: 'All' },
                            ...present.map((option) => ({
                                value: option,
                                label: `${priorityLabels[option]} priority`,
                            })),
                        ]}
                    />
                )}
            </SectionHeader>
            {leads.length === 0 ? (
                <EmptyState title={`No open ${plural.toLowerCase()}`} />
            ) : (
                <CardRow key={chosen} label={heading.label}>
                    {leads
                        .filter(
                            (lead) =>
                                chosen === 'all' || lead.priority === chosen,
                        )
                        .map((lead) => (
                            <LeadCard key={lead.id} lead={lead} />
                        ))}
                </CardRow>
            )}
        </>
    );
}

function LeadCard({ lead }: { lead: NewLead }) {
    return (
        <li className="relative flex w-72 max-w-[82vw] shrink-0 lift snap-start flex-col panel p-5 has-[a:focus-visible]:ring-[3px] has-[a:focus-visible]:ring-ring/50">
            <div className="flex items-start justify-between">
                <PersonAvatar name={lead.contact} className="size-14 text-lg" />
                <span
                    aria-hidden="true"
                    className="flex size-10 items-center justify-center rounded-full border border-border"
                >
                    <ArrowUpRight className="size-4" />
                </span>
            </div>
            <h3 className="mt-4 truncate text-lg leading-tight font-medium">
                <Link
                    href={show(lead.id)}
                    prefetch
                    className="outline-none after:absolute after:inset-0 after:rounded-lg"
                >
                    {lead.contact}
                </Link>
            </h3>
            <p className="mt-1 truncate text-sm text-muted-foreground">
                {lead.title}
            </p>
            {(lead.band || lead.isIncomplete) && (
                <p className="mt-3 flex flex-wrap gap-1.5">
                    {lead.band && <ScoreBandBadge band={lead.band} />}
                    {lead.isIncomplete && (
                        <Badge variant="outline">Form not finished</Badge>
                    )}
                </p>
            )}
            <dl className="mt-5 grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-1.5 text-xs">
                <dt className="text-muted-foreground">
                    {lead.source ? 'Source' : 'Stage'}
                </dt>
                <dd className="row-start-2 min-w-0">
                    <span className="inline-block max-w-full truncate rounded-full bg-well px-3 py-1.5">
                        {lead.source ?? lead.stage}
                    </span>
                </dd>
                <dt className="sr-only">Priority</dt>
                <dd className="col-start-2 row-span-2 row-start-1 grid justify-items-end gap-1.5">
                    <span className="text-muted-foreground">
                        {priorityLabels[lead.priority]} priority
                    </span>
                    <PriorityDots priority={lead.priority} />
                </dd>
            </dl>
            <p className="mt-4 flex items-baseline justify-between gap-2 border-t pt-3 text-xs text-muted-foreground">
                <span className="text-sm font-medium text-foreground">
                    {lead.value === null ? (
                        'No value yet'
                    ) : (
                        <Money amount={lead.value} />
                    )}
                </span>
                {lead.createdAt && (
                    <time dateTime={lead.createdAt}>
                        {timeSince(lead.createdAt)} ago
                    </time>
                )}
            </p>
        </li>
    );
}
