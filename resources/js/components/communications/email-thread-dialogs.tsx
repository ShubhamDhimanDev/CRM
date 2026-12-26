import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    move,
    setPrivate,
} from '@/actions/App/Modules/Communications/Http/Controllers/EmailThreadController';
import { FormDialog } from '@/components/admin/form-dialog';
import { SelectField } from '@/components/admin/select-field';
import { errorWithin, fieldError } from '@/lib/form-errors';
import type { EmailThreadResponse } from '@/types';

type Props = {
    thread: EmailThreadResponse;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Says what a conversation is about, when it was matched wrongly. */
export function MoveThreadDialog({ thread, onClose, onReturnFocus }: Props) {
    const [chosen, setChosen] = useState<string | null>(
        thread.about ? `${thread.about.type}:${thread.about.id}` : null,
    );
    const form = useForm({});

    function submit() {
        const target = thread.moveTargets.find(
            ({ type, id }) => `${type}:${id}` === chosen,
        );

        form.transform(() => ({
            type: target?.type ?? null,
            id: target?.id ?? null,
        }));
        form.submit(move(thread.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormDialog
            title="Move the conversation"
            description="Its emails, and those that follow, are listed there. They stay listed at the contact too."
            submitLabel="Move"
            isProcessing={form.processing}
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <SelectField
                id="thread-about"
                label="What it is about"
                options={thread.moveTargets.map(({ type, id, title }) => ({
                    value: `${type}:${id}`,
                    label: title,
                }))}
                value={chosen}
                onChange={setChosen}
                emptyLabel="Only the contact"
                error={
                    fieldError(form.errors, 'record') ??
                    errorWithin(form.errors, 'id') ??
                    errorWithin(form.errors, 'type')
                }
            />
        </FormDialog>
    );
}

/** Hides a conversation from everybody else, or shows it again. */
export function ThreadPrivacyDialog({ thread, onClose, onReturnFocus }: Props) {
    const form = useForm({ is_private: !thread.isPrivate });

    return (
        <FormDialog
            title={
                thread.isPrivate
                    ? 'Share this conversation?'
                    : 'Make this conversation private?'
            }
            description={
                thread.isPrivate
                    ? 'Everybody who can see the contact or deal can then read its emails.'
                    : 'Only you can then read its emails. Others, the Owner role too, see on the timeline that there was a private email, without its subject.'
            }
            submitLabel={thread.isPrivate ? 'Share' : 'Make private'}
            isProcessing={form.processing}
            error={form.errors.is_private}
            onSubmit={() =>
                form.submit(setPrivate(thread.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        />
    );
}
