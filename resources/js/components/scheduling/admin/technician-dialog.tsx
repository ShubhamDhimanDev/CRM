import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/Admin/TechnicianController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { controlProps } from '@/lib/form-errors';
import type { ListOption, TechnicianSummary } from '@/types';

type Props = {
    /** Null to add one. */
    technician: TechnicianSummary | null;
    users: ListOption[];
    onClose: () => void;
    onReturnFocus: () => void;
};

const DEFAULT_COLOUR = '#2563eb';

/** Adds a technician, or changes one's colour and whether they get jobs. */
export function TechnicianDialog({
    technician,
    users,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        user_id: null as string | null,
        colour: technician?.colour ?? DEFAULT_COLOUR,
        is_active: technician?.isActive ?? true,
    });

    function submit() {
        const options = { preserveScroll: true, onSuccess: onClose };

        if (technician) {
            form.transform(({ colour, is_active }) => ({ colour, is_active }));
            form.submit(update(technician.id), options);
        } else {
            form.transform(({ user_id, colour }) => ({ user_id, colour }));
            form.submit(store(), options);
        }
    }

    return (
        <FormDialog
            title={technician ? technician.name : 'Add a technician'}
            description={
                technician
                    ? 'Jobs that are booked already stay as they are.'
                    : 'Jobs can be booked for them. They need a role that lets them see and complete their jobs.'
            }
            submitLabel={technician ? 'Save' : 'Add'}
            isProcessing={form.processing}
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            {!technician && (
                <SelectField
                    id="user_id"
                    label="User"
                    placeholder="Choose a user"
                    options={users}
                    value={form.data.user_id}
                    onChange={(userId) => form.setData('user_id', userId)}
                    error={form.errors.user_id}
                />
            )}
            <FormField
                id="colour"
                label="Colour in the calendar"
                error={form.errors.colour}
            >
                <input
                    {...controlProps('colour', form.errors.colour)}
                    type="color"
                    value={form.data.colour}
                    onChange={(event) =>
                        form.setData('colour', event.target.value)
                    }
                    className="h-9 w-12 cursor-pointer rounded-md border border-input bg-transparent p-1"
                />
            </FormField>
            {technician && (
                <div className="flex items-center gap-3">
                    <Switch
                        id="is_active"
                        checked={form.data.is_active}
                        onCheckedChange={(isActive) =>
                            form.setData('is_active', isActive)
                        }
                    />
                    <Label htmlFor="is_active">Can get new jobs</Label>
                </div>
            )}
        </FormDialog>
    );
}
