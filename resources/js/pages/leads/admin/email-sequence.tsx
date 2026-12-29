import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    create,
    edit,
    index,
    preview as previewRoute,
    remove,
    store,
    update,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/EmailSequenceController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { TemplatePreview } from '@/components/communications/admin/template-preview';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { SequenceEmailFields } from '@/components/leads/admin/sequence-email-fields';
import type { EditedSequenceEmail } from '@/components/leads/admin/sequence-email-fields';
import { SequenceSwitch } from '@/components/leads/admin/sequence-switch';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import { useTemplatePreview } from '@/hooks/use-template-preview';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { controlProps, fieldError } from '@/lib/form-errors';
import { index as adminIndex } from '@/routes/admin';
import type { BreadcrumbItem, EmailSequencePageProps } from '@/types';

const FIRST_TEXT =
    'Hi {{ contact.first_name | "there" }},\n\n\n\nKind regards,\n{{ deal.owner_name | "Your team" }}\n{{ brand.name }}';

type SequenceForm = {
    name: string;
    stage_id: string | null;
    stops_on_reply: boolean;
    emails: EditedSequenceEmail[];
};

function newEmail(key: string, waitDays: number): EditedSequenceEmail {
    return {
        key,
        id: null,
        wait_value: String(waitDays),
        wait_unit: 'days',
        send_at: '09:00',
        subject: '',
        body: FIRST_TEXT,
        sent: 0,
        opened: 0,
    };
}

function formOf(sequence: EmailSequencePageProps['sequence']): SequenceForm {
    return {
        name: sequence?.name ?? '',
        stage_id: sequence?.stage_id ?? null,
        stops_on_reply: sequence?.stops_on_reply ?? true,
        emails: sequence?.emails.map((email) => ({
            ...email,
            key: String(email.id),
            wait_value: String(email.wait_value),
            send_at: email.send_at ?? '',
        })) ?? [newEmail('new-0', 2)],
    };
}

/** Writes the emails of a sequence, with a preview (DES-0025, #54). */
export default function EmailSequenceAdmin({
    sequence,
    stages,
    mergeFields,
    records,
    preview,
    timezone,
    emailsMax,
}: EmailSequencePageProps) {
    const saveRoute = sequence === null ? store() : update(sequence.id);
    const title = sequence?.name ?? 'New sequence';
    const form = useForm<SequenceForm>(formOf(sequence));
    const { data, processing } = form;
    const [shown, setShown] = useState(data.emails[0].key);
    const [record, setRecord] = useState<string | null>(null);
    const [isRemoving, setIsRemoving] = useState(false);
    const removeButton = useRef<HTMLButtonElement>(null);
    const newEmails = useRef(1);
    const formElement = useRef<HTMLFormElement>(null);
    const result = useTemplatePreview(preview, previewRoute());
    const shownEmail =
        data.emails.find(({ key }) => key === shown) ?? data.emails[0];

    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Admin', href: adminIndex() },
            { title: 'Email sequences', href: index() },
            {
                title,
                href: sequence === null ? create() : edit(sequence.id),
            },
        ],
    });
    useUnsavedChanges(form.isDirty, saveRoute.url);
    useFocusInvalid(formElement, processing);

    function show(
        { subject, body }: EditedSequenceEmail,
        forRecord: string | null = record,
    ) {
        result.refresh({ subject, body, record: forRecord });
    }

    function changeEmail(key: string, change: Partial<EditedSequenceEmail>) {
        const emails = data.emails.map((email) =>
            email.key === key ? { ...email, ...change } : email,
        );
        const changed = emails.find((email) => email.key === key);

        form.setData('emails', emails);
        setShown(key);

        if (changed && ('subject' in change || 'body' in change)) {
            show(changed);
        } else if (changed && key !== shownEmail.key) {
            show(changed);
        }
    }

    function addEmail() {
        const last = data.emails[data.emails.length - 1];
        const wait =
            last.wait_unit === 'days' ? Number(last.wait_value) + 3 : 3;

        form.setData('emails', [
            ...data.emails,
            newEmail(`new-${newEmails.current++}`, wait),
        ]);
    }

    function removeEmail(key: string) {
        const emails = data.emails.filter((email) => email.key !== key);

        // The errors are named by position, which has changed.
        form.clearErrors();
        form.setData('emails', emails);

        if (key === shownEmail.key) {
            setShown(emails[0].key);
            show(emails[0]);
        }
    }

    function save(event: FormEvent) {
        event.preventDefault();

        if (processing) {
            return;
        }

        form.submit(saveRoute, {
            preserveScroll: true,
            // The server puts the emails in order and gives new ones an id.
            onSuccess: ({ props }) => {
                const saved = formOf(
                    (props as unknown as EmailSequencePageProps).sequence,
                );

                form.setDefaults(saved);
                form.setData(saved);
                setShown(saved.emails[0].key);
                show(saved.emails[0]);
            },
        });
    }

    const errorOf = (position: number, field: string) =>
        fieldError(form.errors, `emails.${position}.${field}`) ??
        (data.emails[position].key === shownEmail.key
            ? result.errors[field]
            : undefined);

    return (
        <>
            <Head title={title} />
            <div className="space-y-4">
                <Button variant="ghost" size="sm" className="-ml-3" asChild>
                    <Link href={index()}>
                        <ArrowLeft aria-hidden="true" />
                        All sequences
                    </Link>
                </Button>
                <div className="page-header">
                    <Heading
                        variant="small"
                        title={title}
                        description="Every email waits from the moment the deal enters the stage. When the deal leaves the stage, the rest is not sent."
                    />
                    {sequence !== null && (
                        <SequenceSwitch
                            sequence={{
                                id: sequence.id,
                                name: sequence.name,
                                isActive: sequence.isActive,
                            }}
                            isDisabled={form.isDirty}
                        />
                    )}
                </div>
            </div>

            <form
                ref={formElement}
                onSubmit={save}
                className="grid gap-6"
                autoComplete="off"
            >
                <FormField id="name" label="Name" error={form.errors.name}>
                    <Input
                        {...controlProps('name', form.errors.name)}
                        value={data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        placeholder="Follow up quotes"
                        maxLength={100}
                        readOnly={processing}
                        required
                    />
                </FormField>
                <SelectField
                    id="stage_id"
                    label="Starts when a deal enters"
                    description="Leads from an imported file or an unfinished form do not start it until somebody moves them."
                    options={stages}
                    value={data.stage_id}
                    onChange={(stage) => form.setData('stage_id', stage)}
                    placeholder="Choose a stage"
                    error={form.errors.stage_id}
                />
                <div className="grid gap-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            {...controlProps(
                                'stops_on_reply',
                                form.errors.stops_on_reply,
                            )}
                            checked={data.stops_on_reply}
                            onCheckedChange={(checked) =>
                                form.setData('stops_on_reply', checked)
                            }
                        />
                        <Label htmlFor="stops_on_reply">
                            Stop when the customer replies
                        </Label>
                    </div>
                    <p
                        id="stops_on_reply-description"
                        className="text-sm text-muted-foreground"
                    >
                        The CRM sees replies that reach a connected mailbox.
                    </p>
                </div>

                {data.emails.map((email, position) => (
                    <SequenceEmailFields
                        key={email.key}
                        email={email}
                        number={position + 1}
                        onChange={(change) => changeEmail(email.key, change)}
                        onRemove={
                            data.emails.length > 1
                                ? () => removeEmail(email.key)
                                : null
                        }
                        errorOf={(field) => errorOf(position, field)}
                        mergeFields={mergeFields}
                        timezone={timezone}
                        isReadOnly={processing}
                    />
                ))}
                <InputError role="alert" message={form.errors.emails} />

                {data.emails.length < emailsMax && (
                    <Button
                        type="button"
                        variant="outline"
                        className="justify-self-start"
                        onClick={addEmail}
                        disabled={processing}
                    >
                        <Plus aria-hidden="true" />
                        Add an email
                    </Button>
                )}

                <div className="flex flex-wrap items-center gap-4">
                    <Button type="submit" disabled={processing}>
                        {processing && <Spinner />}
                        Save
                    </Button>
                    {sequence !== null && (
                        <Button
                            ref={removeButton}
                            type="button"
                            variant="ghost"
                            onClick={() => setIsRemoving(true)}
                            disabled={processing}
                        >
                            Delete sequence
                        </Button>
                    )}
                    {form.isDirty && (
                        <p className="text-sm text-muted-foreground">
                            Not saved yet
                        </p>
                    )}
                </div>
            </form>

            {data.emails.length > 1 && (
                <SelectField
                    id="shown-email"
                    label="Email in the preview"
                    options={data.emails.map((email, position) => ({
                        value: email.key,
                        label: `Email ${position + 1}${email.subject ? `: ${email.subject}` : ''}`,
                    }))}
                    value={shownEmail.key}
                    onChange={(key) => {
                        const chosen = data.emails.find(
                            (email) => email.key === key,
                        );

                        if (chosen) {
                            setShown(chosen.key);
                            show(chosen);
                        }
                    }}
                />
            )}
            <TemplatePreview
                result={result}
                records={records}
                record={record}
                onRecordChange={(chosen) => {
                    setRecord(chosen);
                    show(shownEmail, chosen);
                }}
                onRetry={() => show(shownEmail)}
            />

            {sequence !== null && isRemoving && (
                <ConfirmActionDialog
                    title={`Delete ${sequence.name}?`}
                    description="Emails that wait are not sent. What was sent stays on the timeline of the customer."
                    submitLabel="Delete"
                    action={remove(sequence.id)}
                    onClose={() => setIsRemoving(false)}
                    onReturnFocus={() => removeButton.current?.focus()}
                />
            )}
        </>
    );
}
