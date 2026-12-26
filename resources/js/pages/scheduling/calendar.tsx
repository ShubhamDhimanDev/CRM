import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Users } from 'lucide-react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Scheduling/Http/Controllers/CalendarController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { OptionChecklist } from '@/components/option-checklist';
import { BookWindowDialog } from '@/components/scheduling/book-window-dialog';
import { CalendarGrid } from '@/components/scheduling/calendar-grid';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Switch } from '@/components/ui/switch';
import type {
    BookingDay,
    Calendar,
    CalendarPageProps,
    CalendarTechnician,
} from '@/types';

type Range = Partial<{
    view: Calendar['view'];
    date: string;
    technicians: number[];
    cancelled: boolean;
}>;

const visitOptions = {
    only: ['calendar'],
    preserveState: true,
    preserveScroll: true,
    replace: true,
};

/** The booked jobs by technician for a day or a week (DES-0010, TASK-0131). */
export default function CalendarPage({ calendar, canBook }: CalendarPageProps) {
    const [booking, setBooking] = useState<{
        technician: CalendarTechnician;
        day: BookingDay;
    } | null>(null);
    const opener = useRef<HTMLElement | null>(null);
    const isFiltered = calendar.shown.length < calendar.technicians.length;

    setLayoutProps({ breadcrumbs: [{ title: 'Calendar', href: index() }] });

    /** The calendar as it is, with some of it changed. */
    const at = (range: Range) => {
        const technicians =
            range.technicians ?? (isFiltered ? calendar.shown : []);
        const cancelled = range.cancelled ?? calendar.withCancelled;

        return index({
            query: {
                view: range.view ?? calendar.view,
                date: range.date ?? calendar.date,
                ...(technicians.length > 0 && {
                    technicians: technicians.map(String),
                }),
                ...(cancelled && { cancelled: '1' }),
            },
        });
    };
    const go = (range: Range) => router.visit(at(range), visitOptions);

    return (
        <>
            <Head title="Calendar" />
            <div className="space-y-4 px-4 py-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div aria-live="polite">
                        <Heading
                            variant="small"
                            title="Calendar"
                            description={calendar.label}
                        />
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={at({ date: calendar.previous })}
                                {...visitOptions}
                                aria-label={`Previous ${calendar.view}`}
                            >
                                <ChevronLeft aria-hidden="true" />
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={at({ date: calendar.today })}
                                {...visitOptions}
                            >
                                Today
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={at({ date: calendar.next })}
                                {...visitOptions}
                                aria-label={`Next ${calendar.view}`}
                            >
                                <ChevronRight aria-hidden="true" />
                            </Link>
                        </Button>
                        <Input
                            key={calendar.date}
                            type="date"
                            aria-label="Go to a day"
                            defaultValue={calendar.date}
                            className="h-8 w-40"
                            // While typing, the browser reports half a date too.
                            onBlur={(event) => {
                                const { value } = event.target;

                                if (value && value !== calendar.date) {
                                    go({ date: value });
                                }
                            }}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.currentTarget.blur();
                                }
                            }}
                        />
                        <div role="group" aria-label="View" className="flex">
                            {(['day', 'week'] as const).map((view) => (
                                <Button
                                    key={view}
                                    variant={
                                        calendar.view === view
                                            ? 'secondary'
                                            : 'ghost'
                                    }
                                    size="sm"
                                    asChild
                                >
                                    <Link
                                        href={at({ view })}
                                        {...visitOptions}
                                        aria-current={
                                            calendar.view === view
                                                ? 'true'
                                                : undefined
                                        }
                                    >
                                        {view === 'day' ? 'Day' : 'Week'}
                                    </Link>
                                </Button>
                            ))}
                        </div>
                        {calendar.technicians.length > 1 && (
                            <Popover>
                                <PopoverTrigger asChild>
                                    <Button variant="outline" size="sm">
                                        <Users aria-hidden="true" />
                                        {isFiltered
                                            ? `${calendar.shown.length} of ${calendar.technicians.length} technicians`
                                            : 'All technicians'}
                                    </Button>
                                </PopoverTrigger>
                                <PopoverContent align="end" className="w-64">
                                    <OptionChecklist
                                        label="Technicians"
                                        options={calendar.technicians.map(
                                            ({ id, name }) => ({
                                                value: String(id),
                                                label: name,
                                            }),
                                        )}
                                        value={calendar.shown.map(String)}
                                        // With none chosen, everybody is shown.
                                        onChange={(ids) =>
                                            go({ technicians: ids.map(Number) })
                                        }
                                    />
                                </PopoverContent>
                            </Popover>
                        )}
                        <div className="flex items-center gap-2">
                            <Switch
                                id="with-cancelled"
                                checked={calendar.withCancelled}
                                onCheckedChange={(cancelled) =>
                                    go({ cancelled })
                                }
                            />
                            <Label htmlFor="with-cancelled">
                                Show cancelled
                            </Label>
                        </div>
                    </div>
                </div>

                {calendar.technicians.length === 0 ? (
                    <EmptyState
                        title="There is nobody to show"
                        description={
                            canBook
                                ? 'Somebody who manages technicians has to add them first.'
                                : 'You have no booked jobs in this time.'
                        }
                    />
                ) : (
                    <CalendarGrid
                        calendar={calendar}
                        onBook={(technician, day) => {
                            opener.current =
                                document.activeElement as HTMLElement | null;
                            setBooking({ technician, day });
                        }}
                    />
                )}
            </div>

            {booking && (
                <BookWindowDialog
                    {...booking}
                    free={calendar.free}
                    onClose={() => setBooking(null)}
                    onReturnFocus={() => opener.current?.focus()}
                />
            )}
        </>
    );
}
