import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/RoleController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { RoleSummary } from '@/types';

type Props = {
    /** The role to change; leave out to create one. */
    role?: RoleSummary;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Creates a role without permissions, or changes its name and description. */
export function RoleFormDialog({ role, onClose, onReturnFocus }: Props) {
    const form = useForm({
        label: role?.label ?? '',
        description: role?.description ?? '',
    });

    return (
        <FormDialog
            title={role ? `Edit ${role.label}` : 'Add a role'}
            description={
                role
                    ? 'The new name shows everywhere at once. What the role may do stays the same.'
                    : 'A new role may do nothing until you choose its permissions.'
            }
            submitLabel={role ? 'Save' : 'Add role'}
            isProcessing={form.processing}
            error={
                fieldError(form.errors, 'name') ??
                fieldError(form.errors, 'role')
            }
            onSubmit={() =>
                form.submit(role ? update(role.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="role-label" label="Name" error={form.errors.label}>
                <Input
                    {...controlProps('role-label', form.errors.label)}
                    value={form.data.label}
                    onChange={(event) =>
                        form.setData('label', event.target.value)
                    }
                    maxLength={100}
                    required
                />
            </FormField>
            <FormField
                id="role-description"
                label="Description (optional)"
                error={form.errors.description}
            >
                <Textarea
                    {...controlProps(
                        'role-description',
                        form.errors.description,
                    )}
                    value={form.data.description}
                    onChange={(event) =>
                        form.setData('description', event.target.value)
                    }
                    maxLength={255}
                    rows={3}
                />
            </FormField>
        </FormDialog>
    );
}
