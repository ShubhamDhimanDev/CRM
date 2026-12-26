import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import {
    index as dealsIndex,
    show as showDeal,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import {
    create,
    store,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import Heading from '@/components/heading';
import { Section } from '@/components/record-details';
import { BookingDetailFields } from '@/components/scheduling/booking-detail-fields';
import { SlotPicker } from '@/components/scheduling/slot-picker';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import { isSlotOnScreen } from '@/lib/booking-slots';
import type {
    BookingDetailValues,
    BookingSlotValues,
    BookJobPageProps,
} from '@/types';

/** Books a job for a deal in a free time (DES-0010, TASK-0132). */
export default function BookJob({
    deal,
    details,
    choices,
    chosen,
}: BookJobPageProps) {
    const formElement = useRef<HTMLFormElement>(null);
    const form = useForm<BookingSlotValues & BookingDetailValues>({
        technician_id:
            chosen?.technicianId ??
            (choices.technicians.length === 1
                ? choices.technicians[0].id
                : null),
        date: chosen?.date ?? '',
        window: chosen?.start ?? '',
        windows: 1,
        ...details,
    });

    useFocusInvalid(formElement, form.processing);
    setLayoutProps({
        breadcrumbs: [
            { title: 'Deals', href: dealsIndex() },
            { title: deal.title, href: showDeal(deal.id) },
            { title: 'Book a job', href: create(deal.id) },
        ],
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(store(deal.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title={`Book a job for ${deal.title}`} />
            <form
                ref={formElement}
                onSubmit={submit}
                className="mx-auto w-full max-w-3xl space-y-8 px-4 py-6"
            >
                <Heading
                    variant="small"
                    title="Book a job"
                    description={`For ${deal.customer}, ${deal.title}`}
                />

                <Section id="book-time" title="Who and when">
                    <SlotPicker
                        choices={choices}
                        value={form.data}
                        onChange={(slot) => {
                            form.setData((data) => ({ ...data, ...slot }));
                            form.clearErrors();
                        }}
                        errors={form.errors}
                        pageFrom={(from) =>
                            create(deal.id, { query: { from } })
                        }
                    />
                </Section>

                <Section id="book-details" title="Where, and what to know">
                    <BookingDetailFields
                        values={form.data}
                        onChange={(key, value) => form.setData(key, value)}
                        errors={form.errors}
                    />
                </Section>

                <div className="flex flex-wrap gap-2 border-t pt-6">
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            !isSlotOnScreen(choices, form.data)
                        }
                    >
                        {form.processing && <Spinner />}
                        Book job
                    </Button>
                    <Button variant="secondary" asChild>
                        <Link href={showDeal(deal.id)}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}
