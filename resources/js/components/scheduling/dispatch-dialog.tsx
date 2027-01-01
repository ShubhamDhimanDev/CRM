import { useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Modules/Scheduling/Http/Controllers/DispatchController';
import { FormDialog } from '@/components/admin/form-dialog';
import { SelectField } from '@/components/admin/select-field';
import InputError from '@/components/input-error';
import { errorWithin } from '@/lib/form-errors';
import type { DispatchBoard, DispatchJob } from '@/types';

type Props = {
    job: DispatchJob;
    technicianId: number;
    board: DispatchBoard;
    /** Stays on the map afterwards. */
    isOnMap?: boolean;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Gives a job to a technician and a vehicle, at the time it has. */
export function DispatchDialog({
    job,
    technicianId,
    board,
    isOnMap = false,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        technician_id: String(technicianId),
        vehicle_id: job.vehicleId === null ? null : String(job.vehicleId),
        on_map: isOnMap,
    });
    const chosen = board.technicians.find(
        ({ id }) => String(id) === form.data.technician_id,
    );

    return (
        <FormDialog
            title={job.title}
            description={`${board.label}, ${job.window}. The time stays, and the customer gets no message.`}
            submitLabel="Save"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(update(job.id), {
                    preserveScroll: true,
                    // Keeps the page, and with it the map that is drawn.
                    ...(isOnMap ? { only: ['board'] } : {}),
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <SelectField
                id="technician_id"
                label="Technician"
                options={board.technicians
                    .filter(
                        ({ id, canGetJobs }) =>
                            canGetJobs || id === technicianId,
                    )
                    .map(({ id, name }) => ({
                        value: String(id),
                        label: name,
                    }))}
                value={form.data.technician_id}
                onChange={(id) =>
                    // A vehicle was chosen for the technician before.
                    form.setData({
                        ...form.data,
                        technician_id: id ?? '',
                        vehicle_id: null,
                    })
                }
                error={form.errors.technician_id}
            />
            <SelectField
                id="vehicle_id"
                label="Vehicle"
                options={board.vehicles}
                value={form.data.vehicle_id}
                onChange={(id) => form.setData('vehicle_id', id)}
                emptyLabel={
                    chosen?.vehicle
                        ? `The usual one: ${chosen.vehicle}`
                        : 'No vehicle'
                }
                error={form.errors.vehicle_id}
            />
            <InputError
                role="alert"
                message={errorWithin(form.errors, 'booking')}
            />
        </FormDialog>
    );
}
