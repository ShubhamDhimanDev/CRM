import { bookings as bookingsPage } from '@/actions/App/Modules/Portal/Http/Controllers/PortalController';
import { CursorPagination } from '@/components/cursor-pagination';
import { EmptyState } from '@/components/empty-state';
import { PortalBookings } from '@/components/portal/portal-lists';
import { PortalPage } from '@/components/portal/portal-page';
import type { PortalBookingsPageProps } from '@/types';

export default function PortalBookingsPage({
    bookings,
    ...page
}: PortalBookingsPageProps) {
    return (
        <PortalPage {...page} title="Bookings" current={bookingsPage.url()}>
            {bookings.data.length === 0 ? (
                <EmptyState title="You have no bookings yet" />
            ) : (
                <PortalBookings bookings={bookings.data} />
            )}
            <CursorPagination page={bookings} label="Pages of bookings" />
        </PortalPage>
    );
}
