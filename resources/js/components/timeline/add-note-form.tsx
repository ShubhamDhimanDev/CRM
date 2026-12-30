import { useForm } from '@inertiajs/react';
import { Phone, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { storeNote } from '@/actions/App/Modules/Activities/Http/Controllers/TimelineController';
import { FormField } from '@/components/admin/form-field';
import { CallCustomer } from '@/components/timeline/call-customer';
import { LogCallDialog } from '@/components/timeline/log-call-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { controlProps } from '@/lib/form-errors';
import { ENTRY_TEXT_MAX } from '@/lib/timeline';
import type { CallOptions, TimelinePage, TimelineRecord } from '@/types';

/** Writes a note on a record's timeline, calls the customer or logs a call. */
export function AddNoteForm({
    record,
    callOptions,
    clickToCall,
}: {
    record: TimelineRecord;
    callOptions: CallOptions;
    clickToCall: TimelinePage['clickToCall'];
}) {
    const [isCallOpen, setIsCallOpen] = useState(false);
    const noteInput = useRef<HTMLTextAreaElement>(null);
    const callButton = useRef<HTMLButtonElement>(null);
    const form = useForm({ body: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(storeNote({ target: record.type, id: record.id }), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                noteInput.current?.focus();
            },
            onError: () => noteInput.current?.focus(),
        });
    }

    return (
        <>
            <form
                onSubmit={submit}
                autoComplete="off"
                className="space-y-3 panel p-3"
            >
                <FormField
                    id="new-note"
                    label="New note"
                    error={form.errors.body}
                >
                    <Textarea
                        {...controlProps('new-note', form.errors.body)}
                        ref={noteInput}
                        value={form.data.body}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        maxLength={ENTRY_TEXT_MAX}
                        required
                    />
                </FormField>
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {form.processing ? (
                            <Spinner />
                        ) : (
                            <Plus aria-hidden="true" />
                        )}
                        Add note
                    </Button>
                    <Button
                        ref={callButton}
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setIsCallOpen(true)}
                    >
                        <Phone aria-hidden="true" />
                        Log a call
                    </Button>
                </div>
                {clickToCall !== null && (
                    <CallCustomer record={record} state={clickToCall} />
                )}
            </form>
            {/* Outside the form: React passes a submit in a dialog on to it. */}
            {isCallOpen && (
                <LogCallDialog
                    record={record}
                    options={callOptions}
                    onClose={() => setIsCallOpen(false)}
                    onReturnFocus={() => callButton.current?.focus()}
                />
            )}
        </>
    );
}
