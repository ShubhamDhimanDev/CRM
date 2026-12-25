import { useForm } from '@inertiajs/react';
import { storeCall } from '@/actions/App/Modules/Activities/Http/Controllers/TimelineController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { controlProps } from '@/lib/form-errors';
import { ENTRY_TEXT_MAX } from '@/lib/timeline';
import type { CallOptions, TimelineRecord } from '@/types';

type Props = {
    record: TimelineRecord;
    options: CallOptions;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Records a phone call that took place, now or earlier. */
export function LogCallDialog({
    record,
    options,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        direction: options.directions.at(0)?.value ?? '',
        outcome: options.outcomes.at(0)?.value ?? '',
        duration_minutes: '',
        occurred_at: '',
        body: '',
    });

    function submit() {
        form.transform((data) => ({
            ...data,
            // The input has the time on the user's clock, without a timezone.
            occurred_at: data.occurred_at
                ? new Date(data.occurred_at).toISOString()
                : null,
        }));
        form.submit(storeCall({ target: record.type, id: record.id }), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormDialog
            title="Log a call"
            description="A call cannot be edited later. To correct one, delete it or add a note."
            submitLabel="Log call"
            isProcessing={form.processing}
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid items-start gap-4 sm:grid-cols-2">
                <FormField
                    id="call-direction"
                    label="Direction"
                    error={form.errors.direction}
                >
                    <Select
                        value={form.data.direction}
                        onValueChange={(direction) =>
                            form.setData('direction', direction)
                        }
                    >
                        <SelectTrigger
                            {...controlProps(
                                'call-direction',
                                form.errors.direction,
                            )}
                            className="w-full"
                        >
                            <SelectValue placeholder="Choose" />
                        </SelectTrigger>
                        <SelectContent>
                            {options.directions.map(({ value, label }) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField
                    id="call-outcome"
                    label="Outcome"
                    error={form.errors.outcome}
                >
                    <Select
                        value={form.data.outcome}
                        onValueChange={(outcome) =>
                            form.setData('outcome', outcome)
                        }
                    >
                        <SelectTrigger
                            {...controlProps(
                                'call-outcome',
                                form.errors.outcome,
                            )}
                            className="w-full"
                        >
                            <SelectValue placeholder="Choose" />
                        </SelectTrigger>
                        <SelectContent>
                            {options.outcomes.map(({ value, label }) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField
                    id="call-duration"
                    label="Minutes (optional)"
                    error={form.errors.duration_minutes}
                >
                    <Input
                        {...controlProps(
                            'call-duration',
                            form.errors.duration_minutes,
                        )}
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={1440}
                        step={1}
                        value={form.data.duration_minutes}
                        onChange={(event) =>
                            form.setData('duration_minutes', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    id="call-time"
                    label="Time (optional)"
                    description="Leave it empty for now."
                    error={form.errors.occurred_at}
                >
                    <Input
                        {...controlProps('call-time', form.errors.occurred_at)}
                        type="datetime-local"
                        min="2000-01-01T00:00"
                        max="2099-12-31T23:59"
                        value={form.data.occurred_at}
                        onChange={(event) =>
                            form.setData('occurred_at', event.target.value)
                        }
                    />
                </FormField>
            </div>
            <FormField
                id="call-notes"
                label="Notes (optional)"
                error={form.errors.body}
            >
                <Textarea
                    {...controlProps('call-notes', form.errors.body)}
                    maxLength={ENTRY_TEXT_MAX}
                    value={form.data.body}
                    onChange={(event) =>
                        form.setData('body', event.target.value)
                    }
                />
            </FormField>
        </FormDialog>
    );
}
