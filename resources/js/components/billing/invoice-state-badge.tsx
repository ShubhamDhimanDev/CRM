import { Badge } from '@/components/ui/badge';
import type { InvoiceState } from '@/types';

const variants = {
    draft: 'outline',
    issued: 'secondary',
    sent: 'secondary',
    viewed: 'secondary',
    partially_paid: 'secondary',
    overdue: 'destructive',
    paid: 'default',
    credited: 'outline',
    void: 'outline',
    discarded: 'outline',
} as const satisfies Record<InvoiceState, string>;

export function isInvoiceState(value: unknown): value is InvoiceState {
    return typeof value === 'string' && Object.hasOwn(variants, value);
}

type Props = {
    state: InvoiceState;
    /** The server's words, which can say more than the state. */
    label: string;
    needsReview?: boolean;
};

/** The state of an invoice; overdue ones and drafts to review stand out. */
export function InvoiceStateBadge({
    state,
    label,
    needsReview = false,
}: Props) {
    return (
        <span className="flex flex-wrap gap-1">
            <Badge variant={variants[state]}>{label}</Badge>
            {needsReview && <Badge>Needs review</Badge>}
        </span>
    );
}
