import { router, useForm } from '@inertiajs/react';
import { store } from '@/actions/App/Modules/Platform/Http/Controllers/SavedViewController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { controlProps } from '@/lib/form-errors';
import { listQuery } from '@/lib/list-state';
import type { ListSchema, ListState } from '@/types';

type Props = {
    /** The list's address without a query string, opened on the new view. */
    url: string;
    listSchema: ListSchema;
    /** What the list shows now; the view saves it. */
    state: ListState;
    canShare: boolean;
    onClose: () => void;
    onReturnFocus: () => void;
};

/**
 * Saves the filters, sorting and columns shown now as a new personal or
 * shared view (DES-0005 "Saved views"), then opens it.
 */
export function SaveViewDialog({
    url,
    listSchema,
    state,
    canShare,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        name: '',
        visibility: 'personal' as 'personal' | 'shared',
        ...listQuery({ ...state, search: '' }, listSchema, null),
    });

    return (
        <FormDialog
            title="Save view"
            description="Saves the filters, sorting and columns shown now, so you can open them again from the view menu."
            submitLabel="Save view"
            isProcessing={form.processing}
            error={
                form.errors.filters ?? form.errors.sort ?? form.errors.columns
            }
            onSubmit={() =>
                form.submit(store(listSchema.key), {
                    preserveScroll: true,
                    onSuccess: onClose,
                    onFlash: (flash) => {
                        const saved = flash.savedView as
                            | { id?: unknown }
                            | undefined;

                        if (typeof saved?.id === 'number') {
                            router.get(
                                url,
                                { view: saved.id },
                                { preserveScroll: true },
                            );
                        }
                    },
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="view-name" label="Name" error={form.errors.name}>
                <Input
                    {...controlProps('view-name', form.errors.name)}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={100}
                    required
                />
            </FormField>
            {canShare && (
                <div className="flex items-start gap-3">
                    <Checkbox
                        id="view-shared"
                        checked={form.data.visibility === 'shared'}
                        onCheckedChange={(checked) =>
                            form.setData(
                                'visibility',
                                checked === true ? 'shared' : 'personal',
                            )
                        }
                    />
                    <div className="grid gap-1">
                        <Label htmlFor="view-shared">Share with everyone</Label>
                        <p className="text-sm text-muted-foreground">
                            Everyone who can see this list can open the view.
                            Each person still sees only their own records.
                        </p>
                    </div>
                </div>
            )}
        </FormDialog>
    );
}
