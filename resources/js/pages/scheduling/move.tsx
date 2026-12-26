import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import {
    editTime,
    show,
    updateTime,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { index as calendar } from '@/actions/App/Modules/Scheduling/Http/Controllers/CalendarController';
import Heading from '@/components/heading';
import { SlotPicker } from '@/components/scheduling/slot-picker';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import { isSlotOnScreen } from '@/lib/booking-slots';
import type { BookingSlotValues, MoveJobPageProps } from '@/types';

/** Gives a booked job another time or technician (DES-0010, TASK-0132). */
export default function MoveJob({ booking, choices }: MoveJobPageProps) {
    const formElement = useRef<HTMLFormElement>(null);
    const form = useForm<BookingSlotValues>({
        technician_id: booking.technician.id,
        date: '',
        window: '',
        windows: 1,
    });

    useFocusInvalid(formElement, form.processing);
    setLayoutProps({
        breadcrumbs: [
            { title: 'Calendar', href: calendar() },
            { title: booking.title, href: show(booking.id) },
            { title: 'Move', href: editTime(booking.id) },
        ],
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(updateTime(booking.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title={`Move ${booking.title}`} />
            <form
                ref={formElement}
                onSubmit={submit}
                className="mx-auto w-full max-w-3xl space-y-8 px-4 py-6"
            >
                <Heading
                    variant="small"
                    title={`Move ${booking.title}`}
                    description={`Now ${booking.time} with ${booking.technician.name}. The customer gets an email about a new time if that is switched on.`}
                />

                <SlotPicker
                    choices={choices}
                    value={form.data}
                    onChange={(slot) => {
                        form.setData(slot);
                        form.clearErrors();
                    }}
                    errors={form.errors}
                    pageFrom={(from) =>
                        editTime(booking.id, { query: { from } })
                    }
                />

                <div className="flex flex-wrap gap-2 border-t pt-6">
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            !isSlotOnScreen(choices, form.data)
                        }
                    >
                        {form.processing && <Spinner />}
                        Move job
                    </Button>
                    <Button variant="secondary" asChild>
                        <Link href={show(booking.id)}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}
