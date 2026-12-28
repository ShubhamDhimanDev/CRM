import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { destroyBlock } from '@/actions/App/Modules/Scheduling/Http/Controllers/Admin/TechnicianController';
import { FormDialog } from '@/components/admin/form-dialog';
import { MoveButtons } from '@/components/admin/move-buttons';
import { RowActions } from '@/components/admin/row-actions';
import { TechnicianBlockDialog } from '@/components/scheduling/admin/technician-block-dialog';
import { TechnicianDialog } from '@/components/scheduling/admin/technician-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { ListOption, TechnicianBlock, TechnicianSummary } from '@/types';

type Props = {
    technician: TechnicianSummary;
    vehicles: ListOption[];
    position: number;
    count: number;
    onMove: (position: number) => void;
};

type OpenDialog =
    | { kind: 'edit' }
    | { kind: 'block'; block: TechnicianBlock | null }
    | { kind: 'delete-block'; block: TechnicianBlock };

/** One technician with the times they are away. */
export function TechnicianRow({
    technician,
    vehicles,
    position,
    count,
    onMove,
}: Props) {
    const [dialog, setDialog] = useState<OpenDialog | null>(null);
    const row = useRef<HTMLLIElement>(null);
    const deleteForm = useForm({});
    const close = () => setDialog(null);
    // The menu of a deleted entry is gone, so the row takes the focus.
    const focusRow = () => row.current?.focus();

    return (
        <li
            ref={row}
            tabIndex={-1}
            aria-label={technician.name}
            className="space-y-3 panel p-3 outline-none"
        >
            <div className="flex flex-wrap items-center gap-2">
                <span
                    aria-hidden="true"
                    className="size-4 shrink-0 rounded-full border"
                    style={{
                        backgroundColor: technician.colour ?? 'transparent',
                    }}
                />
                <div className="min-w-0 flex-1 basis-48">
                    <p className="font-medium break-words">{technician.name}</p>
                    <p className="text-sm break-words text-muted-foreground">
                        {technician.email}
                        {technician.vehicle && `, ${technician.vehicle.name}`}
                    </p>
                </div>
                {!technician.isUserActive ? (
                    <Badge variant="outline">User deactivated</Badge>
                ) : (
                    !technician.isActive && (
                        <Badge variant="outline">No new jobs</Badge>
                    )
                )}
                {count > 1 && (
                    <MoveButtons
                        label={technician.name}
                        position={position}
                        count={count}
                        onMove={onMove}
                    />
                )}
                <RowActions
                    label={`Actions for ${technician.name}`}
                    actions={[
                        {
                            label: 'Edit',
                            onSelect: () => setDialog({ kind: 'edit' }),
                        },
                    ]}
                />
            </div>

            {technician.blocks.length > 0 && (
                <ul
                    className="divide-y panel text-sm"
                    aria-label={`When ${technician.name} is away`}
                >
                    {technician.blocks.map((block) => (
                        <li
                            key={block.id}
                            className="flex items-center gap-2 px-3 py-1.5"
                        >
                            <p className="min-w-0 flex-1 break-words">
                                {block.label}
                                {block.reason && (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        ({block.reason})
                                    </span>
                                )}
                            </p>
                            <RowActions
                                label={`Actions for ${block.label}`}
                                actions={[
                                    {
                                        label: 'Change',
                                        onSelect: () =>
                                            setDialog({ kind: 'block', block }),
                                    },
                                    {
                                        label: 'Delete',
                                        isDestructive: true,
                                        onSelect: () =>
                                            setDialog({
                                                kind: 'delete-block',
                                                block,
                                            }),
                                    },
                                ]}
                            />
                        </li>
                    ))}
                </ul>
            )}

            <Button
                variant="outline"
                size="sm"
                aria-label={`Enter when ${technician.name} is away`}
                onClick={() => setDialog({ kind: 'block', block: null })}
            >
                <Plus aria-hidden="true" />
                Away
            </Button>

            {dialog?.kind === 'edit' && (
                <TechnicianDialog
                    technician={technician}
                    users={[]}
                    vehicles={vehicles}
                    onClose={close}
                    onReturnFocus={focusRow}
                />
            )}
            {dialog?.kind === 'block' && (
                <TechnicianBlockDialog
                    technician={technician}
                    block={dialog.block}
                    onClose={close}
                    onReturnFocus={focusRow}
                />
            )}
            {dialog?.kind === 'delete-block' && (
                <FormDialog
                    title="Delete this time away?"
                    description={`${technician.name} can be booked again: ${dialog.block.label}.`}
                    submitLabel="Delete"
                    isDestructive
                    isProcessing={deleteForm.processing}
                    onSubmit={() =>
                        deleteForm.submit(
                            destroyBlock([technician.id, dialog.block.id]),
                            { preserveScroll: true, onSuccess: close },
                        )
                    }
                    onClose={close}
                    onReturnFocus={focusRow}
                />
            )}
        </li>
    );
}
