import { useForm } from '@inertiajs/react';
import { updateRoles } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/UserController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RoleChecklist } from '@/components/admin/users/role-checklist';
import { errorWithin } from '@/lib/form-errors';
import type { AssignableRole, UserSummary } from '@/types';

type Props = {
    user: UserSummary;
    roles: AssignableRole[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Changes which roles a user holds. */
export function UserRolesDialog({
    user,
    roles,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({ roles: user.roles.map(({ name }) => name) });

    return (
        <FormDialog
            title={`Roles of ${user.name}`}
            description="Roles decide what someone can do. Without a role they can sign in but do nothing."
            submitLabel="Save roles"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(updateRoles(user.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <RoleChecklist
                roles={roles}
                value={form.data.roles}
                onChange={(value) => form.setData('roles', value)}
                error={errorWithin(form.errors, 'roles')}
            />
        </FormDialog>
    );
}
