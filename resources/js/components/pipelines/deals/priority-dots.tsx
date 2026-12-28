import { cn } from '@/lib/utils';
import type { DealPriority } from '@/types';

const levels: Record<DealPriority, number> = { low: 1, normal: 2, high: 3 };
const colours = ['bg-status-good', 'bg-status-notice', 'bg-status-urgent'];

/** A deal's priority as one to three filled dots; put it in words nearby. */
export function PriorityDots({ priority }: { priority: DealPriority }) {
    return (
        <span
            aria-hidden="true"
            className="inline-flex h-7 items-center gap-1 rounded-full bg-well px-2"
        >
            {colours.map((colour, position) => (
                <span
                    key={colour}
                    className={cn(
                        'size-2.5 rounded-full',
                        position < levels[priority] ? colour : 'bg-input',
                    )}
                />
            ))}
        </span>
    );
}
