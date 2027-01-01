import { useForm, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import { template as templateText } from '@/actions/App/Modules/Communications/Http/Controllers/RecordEmailController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { DraftReply } from '@/components/ai/draft-reply';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { EMAIL_LIMITS } from '@/lib/emails';
import { controlProps, errorWithin, fieldError } from '@/lib/form-errors';
import type { ListOption, TimelineRecord } from '@/types';
import type { RouteDefinition } from '@/wayfinder';

type Props = {
    title: string;
    /** The user's mailbox it is sent from. */
    from?: string;
    action: RouteDefinition<'post'>;
    to: string;
    cc?: string;
    /** An answer keeps the subject of its conversation. */
    hasSubject?: boolean;
    /** Texts to start from, filled in for the record. */
    templates?: { record: TimelineRecord; options: ListOption[] };
    /** Where AI drafts the text; only for an answer. */
    draftRoute?: RouteDefinition<'post'>;
    onClose: () => void;
    onReturnFocus: () => void;
};

type EmailForm = {
    /** The same for every try, so a repeated click sends one email. */
    key: string;
    to: string;
    cc: string;
    subject: string;
    text: string;
    files: File[];
};

/** Writes an email that is sent from the user's own mailbox. */
export function EmailComposer({
    title,
    from,
    action,
    to,
    cc = '',
    hasSubject = false,
    templates,
    draftRoute,
    onClose,
    onReturnFocus,
}: Props) {
    const [key] = useState(() => crypto.randomUUID());
    const form = useForm<EmailForm>({
        key,
        to,
        cc,
        subject: '',
        text: '',
        files: [],
    });
    const [template, setTemplate] = useState<string | null>(null);
    const [templateError, setTemplateError] = useState<string>();
    const loader = useHttp<
        Record<string, never>,
        { subject: string | null; text: string }
    >({});
    const filesError = errorWithin(form.errors, 'files');

    async function fillIn(chosen: string | null) {
        setTemplate(chosen);
        setTemplateError(undefined);

        if (chosen === null || !templates) {
            return;
        }

        try {
            const { subject, text } = await loader.submit(
                templateText({
                    target: templates.record.type,
                    id: templates.record.id,
                    template: chosen,
                }),
            );

            form.setData((data) => ({
                ...data,
                subject: subject ?? data.subject,
                text,
            }));
        } catch {
            setTemplateError('The template could not be loaded.');
        }
    }

    function submit() {
        const bytes = form.data.files.reduce((sum, { size }) => sum + size, 0);

        // Said at once instead of after a long upload.
        if (bytes > EMAIL_LIMITS.megabytes * 1024 * 1024) {
            form.setError(
                'files',
                `The files are larger than ${EMAIL_LIMITS.megabytes} MB together.`,
            );

            return;
        }

        form.submit(action, { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <FormDialog
            title={title}
            description={
                from
                    ? `It is sent from ${from} and also appears in your sent emails there.`
                    : 'It is sent from your own mailbox.'
            }
            submitLabel="Send"
            isProcessing={form.processing}
            error={
                fieldError(form.errors, 'mailbox') ??
                fieldError(form.errors, 'key')
            }
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            {templates && templates.options.length > 0 && (
                <SelectField
                    id="email-template"
                    label="Template"
                    description="Replaces the subject and text below."
                    options={templates.options}
                    value={template}
                    onChange={(chosen) => void fillIn(chosen)}
                    emptyLabel="No template"
                    error={templateError}
                />
            )}
            <FormField
                id="email-to"
                label="To"
                description="Put a comma between addresses."
                error={form.errors.to}
            >
                <Input
                    {...controlProps('email-to', form.errors.to)}
                    required
                    value={form.data.to}
                    onChange={(event) => form.setData('to', event.target.value)}
                />
            </FormField>
            <FormField
                id="email-cc"
                label="Copy to (optional)"
                error={form.errors.cc}
            >
                <Input
                    {...controlProps('email-cc', form.errors.cc)}
                    value={form.data.cc}
                    onChange={(event) => form.setData('cc', event.target.value)}
                />
            </FormField>
            {hasSubject && (
                <FormField
                    id="email-subject"
                    label="Subject"
                    error={form.errors.subject}
                >
                    <Input
                        {...controlProps('email-subject', form.errors.subject)}
                        required
                        maxLength={EMAIL_LIMITS.subject}
                        value={form.data.subject}
                        onChange={(event) =>
                            form.setData('subject', event.target.value)
                        }
                    />
                </FormField>
            )}
            <FormField id="email-text" label="Text" error={form.errors.text}>
                <Textarea
                    {...controlProps('email-text', form.errors.text)}
                    required
                    rows={10}
                    maxLength={EMAIL_LIMITS.text}
                    value={form.data.text}
                    onChange={(event) =>
                        form.setData('text', event.target.value)
                    }
                />
            </FormField>
            {draftRoute && (
                <DraftReply
                    route={draftRoute}
                    text={form.data.text}
                    onChange={(text) => form.setData('text', text)}
                />
            )}
            <FormField
                id="email-files"
                label="Files (optional)"
                description={`Up to ${EMAIL_LIMITS.files} files, ${EMAIL_LIMITS.megabytes} MB together.`}
                error={filesError}
            >
                <Input
                    {...controlProps('email-files', filesError)}
                    type="file"
                    multiple
                    onChange={(event) => {
                        form.clearErrors('files');
                        form.setData('files', [...(event.target.files ?? [])]);
                    }}
                />
            </FormField>
        </FormDialog>
    );
}
