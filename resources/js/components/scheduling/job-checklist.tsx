import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { tick } from '@/actions/App/Modules/Scheduling/Http/Controllers/JobSheetController';
import { Section } from '@/components/record-details';
import { Checkbox } from '@/components/ui/checkbox';
import type { BookingPageProps, JobChecklistItem } from '@/types';

type Props = {
    bookingId: number;
    items: JobChecklistItem[];
    canChange: boolean;
};

/** The checklist of a job. A tick shows at once and is saved behind it. */
export function JobChecklist({ bookingId, items, canChange }: Props) {
    const done = items.filter(({ doneAt }) => doneAt !== null).length;

    function change(label: string, isDone: boolean) {
        router
            .optimistic<BookingPageProps>(({ booking }) => ({
                booking: {
                    ...booking,
                    sheet: {
                        ...booking.sheet,
                        checklist: booking.sheet.checklist.map((item) =>
                            item.label === label
                                ? {
                                      ...item,
                                      doneAt: isDone
                                          ? new Date().toISOString()
                                          : null,
                                      doneBy: null,
                                  }
                                : item,
                        ),
                    },
                },
            }))
            .put(
                tick(bookingId),
                { label, is_done: isDone },
                {
                    // Several can be ticked one right after the other.
                    async: true,
                    preserveScroll: true,
                    only: ['booking'],
                    onError: (errors) => {
                        toast.error(
                            errors.label ??
                                errors.booking ??
                                'The tick was not saved.',
                        );
                    },
                    onNetworkError: () => {
                        toast.error('No connection. The tick was not saved.');
                    },
                },
            );
    }

    return (
        <Section id="job-checklist" title="Checklist">
            <p className="text-sm text-muted-foreground" aria-live="polite">
                {done} of {items.length} done
            </p>
            <ul className="divide-y">
                {items.map((item) => (
                    <li key={item.label}>
                        <label className="flex min-h-12 items-center gap-3 py-2 text-sm">
                            <Checkbox
                                className="size-6"
                                checked={item.doneAt !== null}
                                disabled={!canChange}
                                onCheckedChange={(checked) =>
                                    change(item.label, checked === true)
                                }
                            />
                            <span className="min-w-0 break-words">
                                {item.label}
                                {item.doneBy && (
                                    <span className="block text-xs text-muted-foreground">
                                        {item.doneBy}
                                    </span>
                                )}
                            </span>
                        </label>
                    </li>
                ))}
            </ul>
        </Section>
    );
}
