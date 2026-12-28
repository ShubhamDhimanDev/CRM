import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { show } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { BookingDay, Calendar, CalendarTechnician } from '@/types';

const statusWords = {
    scheduled: null,
    completed: 'Done',
    cancelled: 'Cancelled',
} as const;

/** The jobs, absences and free times of one technician on one day. */
export function CalendarCell({
    calendar,
    technician,
    day,
    onBook,
}: {
    calendar: Calendar;
    technician: CalendarTechnician;
    day: BookingDay;
    onBook: () => void;
}) {
    const isHere = (entry: { technicianId: number; date: string }) =>
        entry.technicianId === technician.id && entry.date === day.date;
    const entries = [
        ...calendar.bookings
            .filter(isHere)
            .map((booking) => ({ kind: 'booking' as const, ...booking })),
        ...calendar.busy
            .filter(isHere)
            .map((busy) => ({ kind: 'busy' as const, ...busy })),
        ...calendar.blocks
            .filter(isHere)
            .map((block) => ({ kind: 'away' as const, ...block })),
    ].sort((a, b) => a.startsAt.localeCompare(b.startsAt));
    const free = calendar.free.filter(isHere).length;

    return (
        <div className="space-y-1.5">
            {entries.length > 0 && (
                <ul className="space-y-1.5">
                    {entries.map((entry, index) => {
                        if (entry.kind !== 'booking') {
                            return (
                                <li
                                    key={`${entry.kind}-${index}`}
                                    className="rounded-xl bg-muted px-2.5 py-1.5 text-xs text-muted-foreground"
                                >
                                    {entry.kind === 'busy' ? 'Busy' : 'Away'}
                                    {entry.window
                                        ? `, ${entry.window}`
                                        : ' all day'}
                                    {entry.kind === 'away' && entry.reason && (
                                        <span className="block break-words">
                                            {entry.reason}
                                        </span>
                                    )}
                                </li>
                            );
                        }

                        const status = statusWords[entry.status];

                        return (
                            <li key={entry.id}>
                                <Link
                                    href={show(entry.id)}
                                    className={cn(
                                        'block rounded-xl border-l-4 border-l-input bg-well px-2.5 py-1.5 text-xs transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                        entry.status !== 'scheduled' &&
                                            'border-l-border text-muted-foreground',
                                    )}
                                    style={
                                        technician.colour
                                            ? {
                                                  borderLeftColor:
                                                      technician.colour,
                                              }
                                            : undefined
                                    }
                                >
                                    <span className="block font-medium">
                                        {entry.window}
                                    </span>
                                    <span
                                        className={cn(
                                            'block break-words',
                                            entry.status === 'cancelled' &&
                                                'line-through',
                                        )}
                                    >
                                        {entry.title}
                                    </span>
                                    <span className="block break-words text-muted-foreground">
                                        {[entry.contact, entry.locality]
                                            .filter(Boolean)
                                            .join(', ')}
                                    </span>
                                    {status && (
                                        <span className="block font-medium">
                                            {status}
                                        </span>
                                    )}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
            {free > 0 && (
                <Button
                    variant="ghost"
                    size="sm"
                    className="h-7 w-full justify-start px-2 text-xs"
                    aria-label={`Book ${technician.name} on ${day.label}, ${free === 1 ? '1 free time' : `${free} free times`}`}
                    onClick={onBook}
                >
                    <Plus aria-hidden="true" />
                    {free} free
                </Button>
            )}
            {entries.length === 0 && free === 0 && (
                <p className="px-2 py-1 text-xs text-muted-foreground">
                    {day.windows.length === 0 ? 'Closed' : 'Nothing'}
                </p>
            )}
        </div>
    );
}
