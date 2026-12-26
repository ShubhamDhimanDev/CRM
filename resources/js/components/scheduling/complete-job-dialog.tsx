import { useForm } from '@inertiajs/react';
import { complete } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';

type Props = {
    booking: { id: number; title: string; window: string; day: string };
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Marks a booked job done. */
export function CompleteJobDialog({ booking, onClose, onReturnFocus }: Props) {
    const form = useForm({ note: '' });

    return (
        <FormDialog
            title="Is this job done?"
            description={`${booking.title}, ${booking.day}, ${booking.window}. You cannot undo this.`}
            submitLabel="Job done"
            closeLabel="Not yet"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'booking')}
            onSubmit={() =>
                form.submit(complete(booking.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField
                id="note"
                label="Note (optional)"
                description="What was done, or what is left to do. The customer does not see it."
                error={form.errors.note}
            >
                <Textarea
                    {...controlProps('note', form.errors.note)}
                    value={form.data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                    maxLength={5000}
                    rows={4}
                />
            </FormField>
        </FormDialog>
    );
}
