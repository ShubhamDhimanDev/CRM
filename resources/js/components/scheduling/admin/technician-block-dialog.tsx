import { useForm } from '@inertiajs/react';
import {
    storeBlock,
    updateBlock,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/Admin/TechnicianController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { controlProps } from '@/lib/form-errors';
import type { TechnicianBlock, TechnicianSummary } from '@/types';

type Props = {
    technician: TechnicianSummary;
    /** Null to add one. */
    block: TechnicianBlock | null;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** When a technician cannot be booked, such as leave or training. */
export function TechnicianBlockDialog({
    technician,
    block,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        all_day: block?.isAllDay ?? true,
        starts_on: block?.startsOn ?? '',
        starts_time: block?.startsTime ?? '09:00',
        ends_on: block?.endsOn ?? '',
        ends_time: block?.endsTime ?? '17:00',
        reason: block?.reason ?? '',
    });
    const field = (
        key: 'starts_on' | 'starts_time' | 'ends_on' | 'ends_time',
    ) => ({
        ...controlProps(key, form.errors[key]),
        value: form.data[key],
        onChange: (event: React.ChangeEvent<HTMLInputElement>) =>
            form.setData(key, event.target.value),
        required: true,
    });
    const showsTimes = !form.data.all_day;
    const endError =
        form.errors.ends_on ??
        (form.errors as Record<string, string | undefined>).ends;

    return (
        <FormDialog
            title={
                block
                    ? `Change when ${technician.name} is away`
                    : `When is ${technician.name} away?`
            }
            description="No jobs can be booked then. Jobs that are booked already stay, and you are told about them."
            submitLabel="Save"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(
                    block
                        ? updateBlock([technician.id, block.id])
                        : storeBlock(technician.id),
                    { preserveScroll: true, onSuccess: onClose },
                )
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="flex items-center gap-3">
                <Switch
                    id="all_day"
                    checked={form.data.all_day}
                    onCheckedChange={(allDay) =>
                        form.setData('all_day', allDay)
                    }
                />
                <Label htmlFor="all_day">Whole days</Label>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="starts_on"
                    label="First day"
                    error={form.errors.starts_on}
                >
                    <Input type="date" {...field('starts_on')} />
                </FormField>
                {showsTimes && (
                    <FormField
                        id="starts_time"
                        label="From"
                        error={form.errors.starts_time}
                    >
                        <Input type="time" {...field('starts_time')} />
                    </FormField>
                )}
                <FormField id="ends_on" label="Last day" error={endError}>
                    <Input
                        type="date"
                        min={form.data.starts_on || undefined}
                        {...field('ends_on')}
                        aria-invalid={endError ? true : undefined}
                    />
                </FormField>
                {showsTimes && (
                    <FormField
                        id="ends_time"
                        label="Until"
                        error={form.errors.ends_time}
                    >
                        <Input type="time" {...field('ends_time')} />
                    </FormField>
                )}
            </div>
            <FormField
                id="reason"
                label="Reason (optional)"
                description="Only those who manage technicians see it."
                error={form.errors.reason}
            >
                <Input
                    {...controlProps('reason', form.errors.reason)}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    maxLength={255}
                />
            </FormField>
        </FormDialog>
    );
}
