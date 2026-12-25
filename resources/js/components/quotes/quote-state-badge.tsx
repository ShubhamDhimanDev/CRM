import { Badge } from '@/components/ui/badge';
import { quoteStateLabels } from '@/lib/quote-states';
import type { QuoteState } from '@/types';

const variants = {
    draft: 'outline',
    sent: 'secondary',
    expired: 'destructive',
    accepted: 'default',
    superseded: 'outline',
    cancelled: 'outline',
} as const satisfies Record<QuoteState, string>;

/** The state of a quote; an expired one stands out. */
export function QuoteStateBadge({ state }: { state: QuoteState }) {
    return <Badge variant={variants[state]}>{quoteStateLabels[state]}</Badge>;
}
