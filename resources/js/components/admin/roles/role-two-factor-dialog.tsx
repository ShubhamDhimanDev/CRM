import { useForm } from '@inertiajs/react';
import { updateTwoFactor } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/RoleController';
import { FormDialog } from '@/components/admin/form-dialog';
import type { RoleSummary } from '@/types';

type Props = {
    role: RoleSummary;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Makes two-factor login a must for the people with a role, or a choice again. */
export function RoleTwoFactorDialog({ role, onClose, onReturnFocus }: Props) {
    const form = useForm({ is_required: !role.requiresTwoFactor });

    return (
        <FormDialog
            title={
                role.requiresTwoFactor
                    ? `Stop requiring two-factor login for ${role.label}?`
                    : `Require two-factor login for ${role.label}?`
            }
            description={
                role.requiresTwoFactor
                    ? 'People with this role can then turn it off and sign in with their password alone, unless another role of theirs requires it.'
                    : 'People with this role who have not set it up are led to their security settings at their next click. They need an authenticator app on their phone.'
            }
            submitLabel={
                role.requiresTwoFactor ? 'Stop requiring it' : 'Require it'
            }
            isDestructive={role.requiresTwoFactor}
            isProcessing={form.processing}
            error={form.errors.is_required}
            onSubmit={() =>
                form.submit(updateTwoFactor(role.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        />
    );
}
