import { FilterBar } from '@/components/filters/filter-bar';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { customers } from '@/lib/campaigns';
import type {
    ActiveListFilter,
    CampaignAudience as Audience,
    ListFilterDefinition,
    MessageChannel,
} from '@/types';

/** Who gets the campaign and why others do not. */
export function AudienceCounts({
    counts,
    channel,
}: {
    counts: Audience['counts'];
    channel: MessageChannel;
}) {
    const isEmail = channel === 'email';
    const leftOut = [
        counts.withoutConsent > 0 &&
            `${counts.withoutConsent.toLocaleString()} did not agree to marketing ${isEmail ? 'emails' : 'SMS'} or unsubscribed`,
        counts.withoutAddress > 0 &&
            `${counts.withoutAddress.toLocaleString()} without ${isEmail ? 'an email address' : 'a phone number'}`,
        counts.bounced > 0 &&
            `${counts.bounced.toLocaleString()} whose emails came back`,
        counts.sameAddress > 0 &&
            `${counts.sameAddress.toLocaleString()} with the same ${isEmail ? 'address' : 'number'} as another contact`,
    ].filter((reason) => reason !== false);

    return (
        <div className="space-y-1 text-sm">
            <p className="font-medium">
                {customers(counts.recipients)} will get it
            </p>
            <p className="text-muted-foreground">
                {counts.matching.toLocaleString()} contacts found.
                {leftOut.length > 0 && ` Left out: ${leftOut.join(', ')}.`}
            </p>
        </div>
    );
}

type Props = {
    channel: MessageChannel;
    definitions: ListFilterDefinition[];
    active: ActiveListFilter[];
    counts: Audience['counts'];
    status: 'current' | 'counting' | 'failed';
    error?: string;
    onChange: (active: ActiveListFilter[]) => void;
    onRetry: () => void;
};

/** Chooses the customers of a campaign with the filters of the contacts list. */
export function CampaignAudience({
    channel,
    definitions,
    active,
    counts,
    status,
    error,
    onChange,
    onRetry,
}: Props) {
    return (
        <section className="space-y-4 panel p-4" aria-label="Who gets it">
            <div className="space-y-1">
                <h3 className="text-sm font-medium">Who gets it</h3>
                <p className="text-sm text-muted-foreground">
                    Everybody who fits all filters. Without a filter, all
                    contacts you can see.
                </p>
            </div>
            <FilterBar
                filters={definitions}
                active={active}
                onChange={onChange}
            />
            <InputError role="alert" message={error} />
            <div role="status">
                {status === 'failed' ? (
                    <span className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        The customers could not be counted.
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={onRetry}
                        >
                            Try again
                        </Button>
                    </span>
                ) : (
                    <div className={status === 'counting' ? 'opacity-50' : ''}>
                        <AudienceCounts counts={counts} channel={channel} />
                    </div>
                )}
            </div>
        </section>
    );
}
