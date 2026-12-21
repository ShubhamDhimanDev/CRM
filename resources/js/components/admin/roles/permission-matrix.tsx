import { useForm } from '@inertiajs/react';
import { Fragment, useEffect, useRef, useState } from 'react';
import { updatePermissions } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/RoleController';
import {
    PermissionControl,
    PermissionValue,
} from '@/components/admin/roles/permission-cell';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { errorWithin } from '@/lib/form-errors';
import type { PermissionGrant, PermissionModule, RoleSummary } from '@/types';

type Props = {
    roles: RoleSummary[];
    modules: PermissionModule[];
};

type ChangedPermission = { name: string; value: PermissionGrant };

/**
 * What every role may do: permissions as rows, roles as columns. One role
 * is edited at a time and saved as a whole, so only its column has controls
 * to tab through.
 */
export function PermissionMatrix({ roles, modules }: Props) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const [changes, setChanges] = useState<Record<string, PermissionGrant>>({});
    const table = useRef<HTMLTableElement>(null);
    const lastEditedId = useRef<number | null>(null);
    const form = useForm<{ permissions: ChangedPermission[] }>({
        permissions: [],
    });

    const editing = roles.find(({ id }) => id === editingId);
    const changed: ChangedPermission[] = editing
        ? Object.entries(changes)
              .filter(([name, value]) => editing.grants[name] !== value)
              .map(([name, value]) => ({ name, value }))
        : [];

    // The button that was pressed is gone in both directions, so the focus
    // goes to the first control of the column, and later back to the button.
    useEffect(() => {
        const target =
            editingId === null
                ? `[data-edit-role="${lastEditedId.current}"]`
                : 'tbody button';

        if (editingId !== null || lastEditedId.current !== null) {
            table.current?.querySelector<HTMLElement>(target)?.focus();
        }

        lastEditedId.current = editingId;
    }, [editingId]);

    function startEditing(role: RoleSummary) {
        form.clearErrors();
        setChanges({});
        setEditingId(role.id);
    }

    function save(role: RoleSummary) {
        form.transform(() => ({ permissions: changed }));
        form.submit(updatePermissions(role.id), {
            preserveScroll: true,
            onSuccess: () => setEditingId(null),
        });
    }

    return (
        <div className="space-y-4">
            <div
                className="overflow-x-auto rounded-lg border focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                role="region"
                aria-label="Permissions by role"
                tabIndex={0}
            >
                <table ref={table} className="w-full border-collapse text-sm">
                    <thead>
                        <tr className="border-b">
                            <th
                                scope="col"
                                className="sticky left-0 z-10 min-w-44 bg-background p-3 text-left align-bottom font-medium sm:min-w-64"
                            >
                                Permission
                            </th>
                            {roles.map((role) => (
                                <th
                                    key={role.id}
                                    scope="col"
                                    className="min-w-28 p-3 align-bottom font-medium"
                                >
                                    <span className="block break-words">
                                        {role.label}
                                    </span>
                                    {role.can.updatePermissions &&
                                        role.id !== editingId && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="mt-2"
                                                data-edit-role={role.id}
                                                aria-label={`Edit what ${role.label} may do`}
                                                disabled={editingId !== null}
                                                onClick={() =>
                                                    startEditing(role)
                                                }
                                            >
                                                Edit
                                            </Button>
                                        )}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    {modules.map((module) => (
                        <tbody key={module.module}>
                            <tr className="border-b bg-muted">
                                <th
                                    scope="colgroup"
                                    colSpan={roles.length + 1}
                                    className="p-3 text-left font-medium"
                                >
                                    <span className="sticky left-3">
                                        {module.label}
                                    </span>
                                </th>
                            </tr>
                            {module.resources.map((resource) => (
                                <Fragment key={resource.label}>
                                    <tr className="border-b bg-muted/40">
                                        <th
                                            scope="colgroup"
                                            colSpan={roles.length + 1}
                                            className="px-3 py-2 text-left text-xs font-medium text-muted-foreground"
                                        >
                                            <span className="sticky left-3">
                                                {resource.label}
                                            </span>
                                        </th>
                                    </tr>
                                    {resource.permissions.map((permission) => (
                                        <tr
                                            key={permission.name}
                                            className="border-b last:border-b-0"
                                        >
                                            <th
                                                scope="row"
                                                className="sticky left-0 z-10 space-y-1 bg-background p-3 text-left font-normal"
                                            >
                                                <span className="block">
                                                    {permission.label}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {permission.description}
                                                </span>
                                                {permission.managesAccess && (
                                                    <Badge variant="outline">
                                                        Manages access
                                                    </Badge>
                                                )}
                                            </th>
                                            {roles.map((role) => {
                                                const grant =
                                                    role.grants[
                                                        permission.name
                                                    ] ?? null;

                                                return (
                                                    <td
                                                        key={role.id}
                                                        className="p-3 text-center"
                                                    >
                                                        {role.id ===
                                                            editingId &&
                                                        permission.isChangeable ? (
                                                            <PermissionControl
                                                                permission={
                                                                    permission
                                                                }
                                                                roleLabel={
                                                                    role.label
                                                                }
                                                                value={
                                                                    permission.name in
                                                                    changes
                                                                        ? changes[
                                                                              permission
                                                                                  .name
                                                                          ]
                                                                        : grant
                                                                }
                                                                onChange={(
                                                                    value,
                                                                ) =>
                                                                    setChanges({
                                                                        ...changes,
                                                                        [permission.name]:
                                                                            value,
                                                                    })
                                                                }
                                                            />
                                                        ) : (
                                                            <PermissionValue
                                                                value={grant}
                                                            />
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </Fragment>
                            ))}
                        </tbody>
                    ))}
                </table>
            </div>

            {editing && (
                <div className="sticky bottom-4 z-20 flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-background p-4 shadow-lg">
                    <div className="text-sm">
                        <p role="status">
                            Editing {editing.label}:{' '}
                            {changed.length === 1
                                ? '1 change'
                                : `${changed.length} changes`}
                        </p>
                        <InputError
                            role="alert"
                            message={errorWithin(form.errors, 'permissions')}
                        />
                    </div>
                    <div className="flex gap-2">
                        <Button
                            variant="secondary"
                            onClick={() => setEditingId(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={form.processing || changed.length === 0}
                            onClick={() => save(editing)}
                        >
                            {form.processing && <Spinner />}
                            Save
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}
