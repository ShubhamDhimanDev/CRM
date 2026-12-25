import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/LostReasonController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { AdminLostReason } from '@/types';

type Props = {
    /** The reason to change; leave out to add one. */
    reason?: AdminLostReason;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Adds a lost reason or changes one. */
export function LostReasonDialog({ reason, onClose, onReturnFocus }: Props) {
    const form = useForm({
        label: reason?.label ?? '',
        requires_note: reason?.requiresNote ?? false,
    });
    const noteError = fieldError(form.errors, 'requires_note');

    return (
        <FormDialog
            title={reason ? `Edit ${reason.label}` : 'Add a reason'}
            description={
                reason
                    ? 'Deals already lost for it show the new wording; their timelines keep the old one.'
                    : 'It goes last in the list people choose from.'
            }
            submitLabel={reason ? 'Save' : 'Add reason'}
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(reason ? update(reason.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField
                id="lost-reason-label"
                label="Reason"
                error={form.errors.label}
            >
                <Input
                    {...controlProps('lost-reason-label', form.errors.label)}
                    value={form.data.label}
                    onChange={(event) =>
                        form.setData('label', event.target.value)
                    }
                    maxLength={100}
                    required
                />
            </FormField>
            <div className="grid gap-2">
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        {...controlProps('lost-reason-note', noteError)}
                        checked={form.data.requires_note}
                        onCheckedChange={(checked) =>
                            form.setData('requires_note', checked === true)
                        }
                    />
                    Choosing it needs a note
                </label>
                <InputError id="lost-reason-note-error" message={noteError} />
            </div>
        </FormDialog>
    );
}
