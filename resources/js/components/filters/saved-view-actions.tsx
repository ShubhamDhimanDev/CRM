import { router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import {
    destroy,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/SavedViewController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { RowActions } from '@/components/admin/row-actions';
import { Input } from '@/components/ui/input';
import { controlProps } from '@/lib/form-errors';
import { listQuery } from '@/lib/list-state';
import type { ListSchema, ListState, SavedView } from '@/types';

type Props = {
    /** The open view; the user may change it. */
    view: SavedView;
    /** Whether filters, sorting or columns differ from the view. */
    isChanged: boolean;
    listSchema: ListSchema;
    state: ListState;
    /** Gets the focus when the view, and so this menu, is gone. */
    viewMenuButton: RefObject<HTMLButtonElement | null>;
};

/** Saves changes to the open view, renames it or deletes it. */
export function SavedViewActions({
    view,
    isChanged,
    listSchema,
    state,
    viewMenuButton,
}: Props) {
    const [dialog, setDialog] = useState<'rename' | 'delete' | null>(null);
    const actionsButton = useRef<HTMLButtonElement>(null);
    const everyone =
        view.visibility === 'shared'
            ? ' It is shared, so this changes it for everyone.'
            : '';

    function saveChanges() {
        const { filters, sort, columns } = listQuery(
            { ...state, search: '' },
            listSchema,
            view.id,
        );

        router.put(
            update.url(view.id),
            { filters, sort, columns },
            { preserveScroll: true, preserveState: true },
        );
    }

    return (
        <>
            <RowActions
                label={`Actions for the view ${view.name}`}
                triggerRef={actionsButton}
                actions={[
                    ...(isChanged
                        ? [
                              {
                                  label: 'Save changes to this view',
                                  onSelect: saveChanges,
                              },
                          ]
                        : []),
                    {
                        label: 'Rename view',
                        onSelect: () => setDialog('rename'),
                    },
                    {
                        label: 'Delete view',
                        onSelect: () => setDialog('delete'),
                        isDestructive: true,
                    },
                ]}
            />

            {dialog === 'rename' && (
                <RenameDialog
                    view={view}
                    description={`Gives the view another name.${everyone}`}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => actionsButton.current?.focus()}
                />
            )}

            {dialog === 'delete' && (
                <DeleteDialog
                    view={view}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => viewMenuButton.current?.focus()}
                />
            )}
        </>
    );
}

type DialogProps = {
    view: SavedView;
    onClose: () => void;
    onReturnFocus: () => void;
};

function RenameDialog({
    view,
    description,
    onClose,
    onReturnFocus,
}: DialogProps & { description: string }) {
    const form = useForm({ name: view.name });

    return (
        <FormDialog
            title="Rename view"
            description={description}
            submitLabel="Rename view"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(update(view.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="view-new-name" label="Name" error={form.errors.name}>
                <Input
                    {...controlProps('view-new-name', form.errors.name)}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={100}
                    required
                />
            </FormField>
        </FormDialog>
    );
}

function DeleteDialog({ view, onClose, onReturnFocus }: DialogProps) {
    const form = useForm({});

    return (
        <FormDialog
            title={`Delete the view “${view.name}”?`}
            description={
                view.visibility === 'shared'
                    ? 'The view is shared, so it goes away for everyone. The records in it stay.'
                    : 'Only the view goes away. The records in it stay.'
            }
            submitLabel="Delete view"
            isDestructive
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(destroy(view.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        />
    );
}
