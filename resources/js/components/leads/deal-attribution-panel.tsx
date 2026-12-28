import type { ReactNode } from 'react';
import { ListCell } from '@/components/data-table/list-cell';
import { Badge } from '@/components/ui/badge';

export type DealAttributionPanelProps = {
    source: string;
    channel: string;
    utmSource: string | null;
    utmMedium: string | null;
    utmCampaign: string | null;
    utmTerm: string | null;
    utmContent: string | null;
    campaign: string | null;
    adset: string | null;
    ad: string | null;
    form: string | null;
    /** The names of the click ids, such as `gclid`. */
    clickIds: string[];
    referrer: string | null;
    landingPage: string | null;
    postcode: string | null;
    locality: string | null;
    serviceArea: string | null;
    isOutOfArea: boolean;
    isIncomplete: boolean;
    capturedAt: string;
};

/**
 * How a deal arrived (Leads); only what is known shows. The page addresses
 * come from outside, so they are plain text and never links.
 */
export function DealAttributionPanel(props: DealAttributionPanelProps) {
    const place = [props.locality, props.postcode].filter(Boolean).join(' ');
    const details: [label: string, value: ReactNode][] = [
        ['Source', props.source],
        ['Channel', props.channel],
        [
            'Form',
            props.isIncomplete && (
                <Badge variant="outline">Not finished by the customer</Badge>
            ),
        ],
        ['Captured', <ListCell type="date" value={props.capturedAt} />],
        ['Ad campaign', props.campaign],
        ['Ad set', props.adset],
        ['Ad', props.ad],
        ['Ad form', props.form],
        ['UTM source', props.utmSource],
        ['UTM medium', props.utmMedium],
        ['UTM campaign', props.utmCampaign],
        ['UTM term', props.utmTerm],
        ['UTM content', props.utmContent],
        ['Click ids', props.clickIds.join(', ')],
        ['Came from', props.referrer],
        ['Landing page', props.landingPage],
        ['Location', place],
        [
            'Service area',
            props.isOutOfArea ? (
                <Badge variant="outline">Out of area</Badge>
            ) : (
                props.serviceArea
            ),
        ],
    ];

    return (
        <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
            {details
                .filter(([, value]) => Boolean(value))
                .map(([label, value]) => (
                    <div key={label} className="min-w-0 text-sm">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="break-words">{value}</dd>
                    </div>
                ))}
        </dl>
    );
}
