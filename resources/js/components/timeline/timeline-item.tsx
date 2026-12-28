import { useRef, useState } from 'react';
import { RowActions } from '@/components/admin/row-actions';
import type { RowAction } from '@/components/admin/row-actions';
import { ListCell } from '@/components/data-table/list-cell';
import { EntryContent } from '@/components/timeline/entry-content';
import {
    DeleteEntryDialog,
    EditNoteDialog,
} from '@/components/timeline/entry-dialogs';
import { iconFor } from '@/lib/icons';
import type { TimelineEntry } from '@/types';

type Props = {
    entry: TimelineEntry;
    /** Takes the focus when the entry, with its menu button, is deleted. */
    onDeleted: () => void;
};

/** One timeline entry, with a menu for the notes and calls the user may change. */
export function TimelineItem({ entry, onDeleted }: Props) {
    const [dialog, setDialog] = useState<'edit' | 'delete' | null>(null);
    const menuButton = useRef<HTMLButtonElement>(null);
    const isDeleted = useRef(false);
    const Icon = iconFor(entry.icon);
    const actions: RowAction[] = [];

    if (entry.canEdit) {
        actions.push({ label: 'Edit', onSelect: () => setDialog('edit') });
    }

    if (entry.canDelete) {
        actions.push({
            label: 'Delete',
            onSelect: () => setDialog('delete'),
            isDestructive: true,
        });
    }

    return (
        <li className="flex gap-3 text-sm">
            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-card text-muted-foreground shadow-panel in-[.panel]:bg-well in-[.panel]:shadow-none">
                <Icon className="size-4" aria-hidden="true" />
            </span>
            <div className="min-w-0 flex-1 space-y-1">
                <EntryContent entry={entry} />
                <p className="text-muted-foreground">
                    {entry.actor && `${entry.actor.name}, `}
                    <ListCell type="date" value={entry.occurredAt} />
                </p>
            </div>
            <RowActions
                label={`Actions for ${entry.summary}`}
                actions={actions}
                triggerRef={menuButton}
            />
            {dialog === 'edit' && (
                <EditNoteDialog
                    entry={entry}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => menuButton.current?.focus()}
                />
            )}
            {dialog === 'delete' && (
                <DeleteEntryDialog
                    entry={entry}
                    onDeleted={() => {
                        isDeleted.current = true;
                    }}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => {
                        if (isDeleted.current) {
                            onDeleted();
                        } else {
                            menuButton.current?.focus();
                        }
                    }}
                />
            )}
        </li>
    );
}
