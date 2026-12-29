import { useForm } from '@inertiajs/react';
import { leave } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { FormDialog } from '@/components/admin/form-dialog';
import { SelectField } from '@/components/admin/select-field';
import { fieldError } from '@/lib/form-errors';

type Props = {
    booking: {
        id: number;
        title: string;
        customer: string;
        isReachable: boolean;
    };
    onClose: () => void;
    onReturnFocus: () => void;
};

const NO_TIME = 'none';

const choices = [
    { value: '10', label: '10 minutes' },
    { value: '15', label: '15 minutes' },
    { value: '20', label: '20 minutes' },
    { value: '30', label: '30 minutes' },
    { value: '45', label: '45 minutes' },
    { value: '60', label: '1 hour' },
    { value: '90', label: '1 hour 30 minutes' },
    { value: NO_TIME, label: 'Do not give a time' },
];

/** Tells the customer that the technician left for the job (DES-0029). */
export function LeaveForJobDialog({ booking, onClose, onReturnFocus }: Props) {
    const form = useForm({ minutes: '30' });

    form.transform(({ minutes }) => ({
        minutes: minutes === NO_TIME ? null : minutes,
    }));

    return (
        <FormDialog
            title="Are you on your way?"
            description={
                booking.isReachable
                    ? `${booking.title}. ${booking.customer} gets an email with the time you expect to arrive, if that is switched on.`
                    : `${booking.title}. ${booking.customer} has no email address, so please call them.`
            }
            submitLabel="On my way"
            closeLabel="Not yet"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'booking')}
            onSubmit={() =>
                form.submit(leave(booking.id), {
                    // The job opens at its top, where it says whether the customer was told.
                    preserveScroll: 'errors',
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <SelectField
                id="minutes"
                label="How long does it take you?"
                value={form.data.minutes}
                options={choices}
                onChange={(minutes) =>
                    form.setData('minutes', minutes ?? NO_TIME)
                }
                error={form.errors.minutes}
            />
        </FormDialog>
    );
}
