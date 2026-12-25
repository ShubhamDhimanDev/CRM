import { useRef, useState } from 'react';
import { archive } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/ServiceAreaController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { RowActions } from '@/components/admin/row-actions';
import { EditServiceAreaDialog } from '@/components/leads/admin/service-area-dialog';
import type { ServiceAreaSummary } from '@/types';

type Props = {
    area: ServiceAreaSummary;
    /** Archiving takes this row away, and the focus with it. */
    onArchived: () => void;
};

/** One service area and its changes. */
export function ServiceAreaRow({ area, onArchived }: Props) {
    const [dialog, setDialog] = useState<'edit' | 'archive' | null>(null);
    const menuButton = useRef<HTMLButtonElement>(null);

    return (
        <li className="flex items-center gap-2 rounded-lg border p-3">
            <div className="min-w-0 flex-1">
                <p className="font-medium break-words">{area.name}</p>
                <p className="text-sm text-muted-foreground">
                    {area.postcodes.toLocaleString()}{' '}
                    {area.postcodes === 1 ? 'postcode' : 'postcodes'} ·{' '}
                    {area.localities.toLocaleString()}{' '}
                    {area.localities === 1 ? 'town' : 'towns'}
                </p>
            </div>
            <RowActions
                label={`Actions for ${area.name}`}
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
                <EditServiceAreaDialog
                    area={area}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => menuButton.current?.focus()}
                />
            )}

            {dialog === 'archive' && (
                <ConfirmActionDialog
                    title={`Archive ${area.name}?`}
                    description="New leads are no longer matched to it. Deals in the area keep it. You can restore it later."
                    submitLabel="Archive area"
                    action={archive(area.id)}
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
