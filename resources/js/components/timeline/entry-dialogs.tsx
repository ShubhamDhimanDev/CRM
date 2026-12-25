import { useForm } from '@inertiajs/react';
import {
    destroyCall,
    destroyNote,
    updateNote,
} from '@/actions/App/Modules/Activities/Http/Controllers/TimelineController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';
import { ENTRY_TEXT_MAX, NOTE_TYPE } from '@/lib/timeline';
import type { TimelineEntry } from '@/types';

type Props = {
    entry: TimelineEntry;
    onClose: () => void;
    onReturnFocus: () => void;
};

export function EditNoteDialog({ entry, onClose, onReturnFocus }: Props) {
    const form = useForm({ body: entry.body ?? '' });

    return (
        <FormDialog
            title="Edit note"
            description="The audit log keeps the earlier text."
            submitLabel="Save"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'entry')}
            onSubmit={() =>
                form.submit(updateNote(entry.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="edit-note" label="Note" error={form.errors.body}>
                <Textarea
                    {...controlProps('edit-note', form.errors.body)}
                    className="min-h-32"
                    maxLength={ENTRY_TEXT_MAX}
                    required
                    value={form.data.body}
                    onChange={(event) =>
                        form.setData('body', event.target.value)
                    }
                />
            </FormField>
        </FormDialog>
    );
}

/** Confirms deleting a note or call log. */
export function DeleteEntryDialog({
    entry,
    onDeleted,
    onClose,
    onReturnFocus,
}: Props & { onDeleted: () => void }) {
    const form = useForm({});
    const isNote = entry.type === NOTE_TYPE;

    return (
        <FormDialog
            title={isNote ? 'Delete this note?' : 'Delete this call log?'}
            description={
                <>
                    <span className="block break-words">{entry.summary}</span>
                    It disappears from the timeline. The audit log keeps what it
                    said.
                </>
            }
            submitLabel={isNote ? 'Delete note' : 'Delete call log'}
            isDestructive
            isProcessing={form.processing}
            error={fieldError(form.errors, 'entry')}
            onSubmit={() =>
                form.submit((isNote ? destroyNote : destroyCall)(entry.id), {
                    preserveScroll: true,
                    onSuccess: () => {
                        onDeleted();
                        onClose();
                    },
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        />
    );
}
