import { router } from '@inertiajs/react';
import { useState } from 'react';
import { create } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { RecordPicker } from '@/components/record-picker';
import type { PickedRecord } from '@/components/record-picker';
import type { BookingDay, CalendarTechnician, FreeWindow } from '@/types';

type Props = {
    technician: CalendarTechnician;
    day: BookingDay;
    free: FreeWindow[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Chooses a free time and the deal, then goes on to the booking form. */
export function BookWindowDialog({
    technician,
    day,
    free,
    onClose,
    onReturnFocus,
}: Props) {
    const windows = free
        .filter(
            ({ technicianId, date }) =>
                technicianId === technician.id && date === day.date,
        )
        .map(({ index }) => day.windows[index]);
    const [start, setStart] = useState(windows[0]?.start ?? '');
    const [deal, setDeal] = useState<PickedRecord | null>(null);
    const [isMissing, setIsMissing] = useState(false);
    const [isLoading, setIsLoading] = useState(false);

    function next() {
        if (!deal) {
            setIsMissing(true);

            return;
        }

        router.visit(
            create(Number(deal.id), {
                query: {
                    from: day.date,
                    window: start,
                    technician: technician.id,
                },
            }),
            {
                onStart: () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
            },
        );
    }

    return (
        <FormDialog
            title={`Book ${technician.name}`}
            description={day.label}
            submitLabel="Next"
            isProcessing={isLoading}
            onSubmit={next}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <SelectField
                id="start"
                label="Time"
                options={windows.map((window) => ({
                    value: window.start,
                    label: `${window.startLabel} - ${window.endLabel}`,
                }))}
                value={start}
                onChange={(chosen) => setStart(chosen ?? '')}
            />
            <FormField
                id="deal"
                label="Deal"
                description="Only open deals can be booked."
                error={isMissing && !deal ? 'Choose a deal.' : undefined}
            >
                <RecordPicker
                    id="deal"
                    types={['pipelines.deal']}
                    noun="deal"
                    placeholder="Find a deal"
                    value={deal}
                    onChange={setDeal}
                    error={isMissing && !deal ? 'Choose a deal.' : undefined}
                />
            </FormField>
        </FormDialog>
    );
}
