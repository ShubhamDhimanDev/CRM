import { CalendarCell } from '@/components/scheduling/calendar-cell';
import { useIsMobile } from '@/hooks/use-mobile';
import { cn } from '@/lib/utils';
import type { BookingDay, Calendar, CalendarTechnician } from '@/types';

type Props = {
    calendar: Calendar;
    onBook: (technician: CalendarTechnician, day: BookingDay) => void;
};

/**
 * The technicians by day: a table, or on a small screen one day below the
 * other.
 */
export function CalendarGrid({ calendar, onBook }: Props) {
    const isMobile = useIsMobile();
    const technicians = calendar.technicians.filter(({ id }) =>
        calendar.shown.includes(id),
    );
    const cell = (technician: CalendarTechnician, day: BookingDay) => (
        <CalendarCell
            calendar={calendar}
            technician={technician}
            day={day}
            onBook={() => onBook(technician, day)}
        />
    );

    if (isMobile) {
        return (
            <div className="space-y-6">
                {calendar.days.map((day) => (
                    <section
                        key={day.date}
                        aria-labelledby={`day-${day.date}`}
                        className="space-y-3"
                    >
                        <h2
                            id={`day-${day.date}`}
                            className="text-sm font-medium"
                        >
                            {day.label}
                            {day.isToday && ' (today)'}
                        </h2>
                        <ul className="divide-y rounded-lg border">
                            {technicians.map((technician) => (
                                <li
                                    key={technician.id}
                                    className="space-y-2 p-3"
                                >
                                    <h3 className="text-sm">
                                        {technician.name}
                                    </h3>
                                    {cell(technician, day)}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        );
    }

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table
                className={cn(
                    'w-full table-fixed text-sm',
                    calendar.days.length > 1 && 'min-w-[60rem]',
                )}
            >
                <caption className="sr-only">
                    Booked jobs, {calendar.label}
                </caption>
                <thead>
                    <tr className="border-b">
                        <th
                            scope="col"
                            className="w-36 p-2 text-left font-medium"
                        >
                            Technician
                        </th>
                        {calendar.days.map((day) => (
                            <th
                                key={day.date}
                                scope="col"
                                aria-current={day.isToday ? 'date' : undefined}
                                className={cn(
                                    'border-l p-2 text-left font-medium',
                                    day.isToday && 'bg-accent',
                                )}
                            >
                                {day.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {technicians.map((technician) => (
                        <tr
                            key={technician.id}
                            className="border-b last:border-0"
                        >
                            <th
                                scope="row"
                                className="p-2 text-left align-top font-medium break-words"
                            >
                                {technician.name}
                            </th>
                            {calendar.days.map((day) => (
                                <td
                                    key={day.date}
                                    className="border-l p-1.5 align-top"
                                >
                                    {cell(technician, day)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
