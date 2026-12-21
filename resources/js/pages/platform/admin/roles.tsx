import { Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/RoleController';
import { PermissionMatrix } from '@/components/admin/roles/permission-matrix';
import { RoleFormDialog } from '@/components/admin/roles/role-form-dialog';
import { RoleRow } from '@/components/admin/roles/role-row';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { RolesPageProps } from '@/types';

export default function Roles({
    roles,
    permissionModules,
    can,
}: RolesPageProps) {
    useAdminBreadcrumbs('Roles', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Head title="Roles" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Roles"
                    description="A role decides what people see and do. Someone with several roles may do everything any of them allows."
                />
                {can.update && (
                    <Button
                        ref={addButton}
                        size="sm"
                        onClick={() => setIsAdding(true)}
                    >
                        Add a role
                    </Button>
                )}
            </div>

            <ul className="space-y-2" aria-label="Roles">
                {roles.map((role) => (
                    <RoleRow
                        key={role.id}
                        role={role}
                        onGone={() => addButton.current?.focus()}
                    />
                ))}
            </ul>

            <section className="space-y-4">
                <Heading
                    variant="small"
                    title="Permissions"
                    description="Own means their own records, Team adds the records of their teams and the teams under them, and All means every record. An Owner may always do everything."
                />
                <PermissionMatrix roles={roles} modules={permissionModules} />
            </section>

            {isAdding && (
                <RoleFormDialog
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}
