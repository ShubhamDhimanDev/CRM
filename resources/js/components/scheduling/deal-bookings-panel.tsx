import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import {
    create,
    show,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { BookingStatusBadge } from '@/components/scheduling/booking-status-badge';
import { Button } from '@/components/ui/button';
import type { BookingStatus } from '@/types';

export type DealBookingsPanelProps = {
    dealId: number;
    /** The latest first. */
    bookings: {
        id: number;
        time: string;
        technician: string;
        status: BookingStatus;
    }[];
    /** All the deal's jobs the user can see; at most 20 are listed. */
    total: number;
    canCreate: boolean;
};

/** The booked jobs of a deal on the deal page (Scheduling). */
export function DealBookingsPanel({
    dealId,
    bookings,
    total,
    canCreate,
}: DealBookingsPanelProps) {
    return (
        <div className="space-y-3">
            {bookings.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No jobs booked for this deal.
                </p>
            ) : (
                <ul
                    className="divide-y rounded-md border"
                    aria-label="Booked jobs"
                >
                    {bookings.map((booking) => (
                        <li
                            key={booking.id}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2 text-sm"
                        >
                            <div className="min-w-0">
                                <Link
                                    href={show(booking.id)}
                                    className="font-medium underline-offset-4 hover:underline"
                                >
                                    {booking.time}
                                </Link>
                                <p className="break-words text-muted-foreground">
                                    {booking.technician}
                                </p>
                            </div>
                            <BookingStatusBadge status={booking.status} />
                        </li>
                    ))}
                </ul>
            )}
            {total > bookings.length && (
                <p className="text-sm text-muted-foreground">
                    Showing {bookings.length} of {total} jobs.
                </p>
            )}
            {canCreate && (
                <Button variant="outline" size="sm" asChild>
                    <Link href={create(dealId)}>
                        <Plus aria-hidden="true" />
                        Book a job
                    </Link>
                </Button>
            )}
        </div>
    );
}
