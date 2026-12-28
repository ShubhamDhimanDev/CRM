import { cn } from '@/lib/utils';
import type { ScoreBandBadge as Band } from '@/types';

/** From the highest band down; every band after these looks the same. */
const dots = ['bg-status-urgent', 'bg-status-notice'];

/** The band of a lead's score, such as Hot. */
export function ScoreBandBadge({ band }: { band: Band }) {
    return (
        <span className="inline-flex max-w-full items-center gap-1.5 rounded-full bg-well px-2.5 py-1 text-xs font-medium">
            <span
                aria-hidden="true"
                className={cn(
                    'size-2 shrink-0 rounded-full',
                    dots[band.rank] ?? 'bg-muted-foreground',
                )}
            />
            <span className="truncate">{band.label}</span>
        </span>
    );
}
