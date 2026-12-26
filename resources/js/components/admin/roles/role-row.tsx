import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { destroy } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/RoleController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RoleFormDialog } from '@/components/admin/roles/role-form-dialog';
import { RoleTwoFactorDialog } from '@/components/admin/roles/role-two-factor-dialog';
import { RowActions } from '@/components/admin/row-actions';
import type { RowAction } from '@/components/admin/row-actions';
import { Badge } from '@/components/ui/badge';
import { fieldError } from '@/lib/form-errors';
import type { RoleSummary } from '@/types';

type Props = {
    role: RoleSummary;
    /** Moves the focus elsewhere once the deleted row is gone. */
    onGone: () => void;
};

function peopleCount(count: number): string {
    if (count === 0) {
        return 'Nobody has this role';
    }

    return count === 1 ? '1 person' : `${count} people`;
}

/** One role with its details, to rename or delete. */
export function RoleRow({ role, onGone }: Props) {
    const [dialog, setDialog] = useState<
        'edit' | 'two-factor' | 'delete' | null
    >(null);
    const menuButton = useRef<HTMLButtonElement>(null);
    const deleteForm = useForm({});

    const actions: RowAction[] = [];

    if (role.can.update) {
        actions.push({
            label: 'Edit name and description',
            onSelect: () => setDialog('edit'),
        });
    }

    if (role.can.setTwoFactor) {
        actions.push({
            label: role.requiresTwoFactor
                ? 'Stop requiring two-factor login'
                : 'Require two-factor login',
            onSelect: () => setDialog('two-factor'),
        });
    }

    if (role.can.delete) {
        actions.push({
            label: 'Delete',
            onSelect: () => setDialog('delete'),
            isDestructive: true,
        });
    }

    function returnFocus() {
        if (menuButton.current) {
            menuButton.current.focus();
        } else {
            onGone();
        }
    }

    return (
        <li className="flex items-start justify-between gap-3 rounded-lg border p-4">
            <div className="min-w-0 space-y-1 text-sm">
                <div className="flex flex-wrap items-center gap-2">
                    <h4 className="text-base font-medium break-words">
                        {role.label}
                    </h4>
                    {role.isSystem && (
                        <Badge variant="secondary">Built in</Badge>
                    )}
                    {role.privileged && (
                        <Badge variant="outline">Manages access</Badge>
                    )}
                    {role.requiresTwoFactor && (
                        <Badge variant="outline">
                            Two-factor login required
                        </Badge>
                    )}
                </div>
                {role.description && (
                    <p className="break-words">{role.description}</p>
                )}
                <p className="text-muted-foreground">
                    {peopleCount(role.userCount)}
                    {role.blockedReason && `. ${role.blockedReason}`}
                </p>
            </div>

            <RowActions
                label={`Actions for the ${role.label} role`}
                actions={actions}
                triggerRef={menuButton}
            />

            {dialog === 'edit' && (
                <RoleFormDialog
                    role={role}
                    onClose={() => setDialog(null)}
                    onReturnFocus={returnFocus}
                />
            )}

            {dialog === 'two-factor' && (
                <RoleTwoFactorDialog
                    role={role}
                    onClose={() => setDialog(null)}
                    onReturnFocus={returnFocus}
                />
            )}

            {dialog === 'delete' && (
                <FormDialog
                    title={`Delete ${role.label}?`}
                    description="The role and its permissions are removed. This cannot be undone."
                    submitLabel="Delete"
                    isDestructive
                    isProcessing={deleteForm.processing}
                    error={fieldError(deleteForm.errors, 'role')}
                    onSubmit={() =>
                        deleteForm.submit(destroy(role.id), {
                            preserveScroll: true,
                            onSuccess: () => setDialog(null),
                        })
                    }
                    onClose={() => setDialog(null)}
                    onReturnFocus={returnFocus}
                />
            )}
        </li>
    );
}
