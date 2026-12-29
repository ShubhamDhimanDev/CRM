import { Truck } from 'lucide-react';
import type { OnTheWay } from '@/types';

/** Since when the technician is on the way, and when they arrive. */
export function OnTheWayNote({ onTheWay }: { onTheWay: OnTheWay }) {
    return (
        <p className="flex gap-2 text-sm font-medium">
            <Truck aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            On the way since {onTheWay.since}
            {onTheWay.arrival && `, arriving at about ${onTheWay.arrival}`}
        </p>
    );
}
