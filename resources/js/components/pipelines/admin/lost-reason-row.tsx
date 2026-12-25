import { useRef, useState } from 'react';
import { archive } from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/LostReasonController';
import { MoveButtons } from '@/components/admin/move-buttons';
import { RowActions } from '@/components/admin/row-actions';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { LostReasonDialog } from '@/components/pipelines/admin/lost-reason-dialog';
import { Badge } from '@/components/ui/badge';
import type { AdminLostReason } from '@/types';

type Props = {
    reason: AdminLostReason;
    position: number;
    count: number;
    onMove: (position: number) => void;
    /** Archiving takes this row away, and the focus with it. */
    onArchived: () => void;
};

/** One active lost reason and its changes. */
export function LostReasonRow({
    reason,
    position,
    count,
    onMove,
    onArchived,
}: Props) {
    const [dialog, setDialog] = useState<'edit' | 'archive' | null>(null);
    const menuButton = useRef<HTMLButtonElement>(null);

    return (
        <li className="flex items-center gap-2 rounded-lg border p-3">
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2 font-medium break-words">
                    {reason.label}
                    {reason.requiresNote && (
                        <Badge variant="outline">Note required</Badge>
                    )}
                </p>
                <p className="text-sm text-muted-foreground">
                    {reason.deals}{' '}
                    {reason.deals === 1 ? 'lost deal' : 'lost deals'}
                </p>
            </div>
            {count > 1 && (
                <MoveButtons
                    label={reason.label}
                    position={position}
                    count={count}
                    onMove={onMove}
                />
            )}
            <RowActions
                label={`Actions for ${reason.label}`}
                actions={[
                    { label: 'Edit', onSelect: () => setDialog('edit') },
                    {
                        label: 'Archive',
                        isDestructive: true,
                        onSelect: () => setDialog('archive'),
                    },
                ]}
                triggerRef={menuButton}
            />

            {dialog === 'edit' && (
                <LostReasonDialog
                    reason={reason}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => menuButton.current?.focus()}
                />
            )}

            {dialog === 'archive' && (
                <ConfirmActionDialog
                    title={`Archive ${reason.label}?`}
                    description="It can no longer be chosen. Deals lost for it keep it. You can restore it later."
                    submitLabel="Archive reason"
                    action={archive(reason.id)}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() =>
                        menuButton.current
                            ? menuButton.current.focus()
                            : onArchived()
                    }
                />
            )}
        </li>
    );
}
