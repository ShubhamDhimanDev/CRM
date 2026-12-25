import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    edit,
    index,
    preview as previewRoute,
    update,
} from '@/actions/App/Modules/Communications/Http/Controllers/Admin/TemplateController';
import { MergeTextField } from '@/components/communications/admin/merge-text-field';
import { TemplatePreview } from '@/components/communications/admin/template-preview';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import { useTemplatePreview } from '@/hooks/use-template-preview';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { index as adminIndex } from '@/routes/admin';
import type { BreadcrumbItem, TemplatePageProps } from '@/types';

/** Writes one message to customers, with a preview (DES-0008, #53). */
export default function TemplateAdmin({
    template,
    mergeFields,
    records,
    preview,
}: TemplatePageProps) {
    const address = { template: template.key, channel: template.channel };
    const saveRoute = update(address);
    const isEmail = template.channel === 'email';
    const form = useForm({ subject: template.subject, body: template.body });
    const [record, setRecord] = useState<string | null>(null);
    const result = useTemplatePreview(preview, previewRoute(address));
    const formElement = useRef<HTMLFormElement>(null);
    const { data, processing } = form;
    const errors = { ...result.errors, ...form.errors };
    const hasChanges =
        data.subject !== template.subject || data.body !== template.body;

    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Admin', href: adminIndex() },
            { title: 'Message templates', href: index() },
            { title: template.label, href: edit(address) },
        ],
    });
    useUnsavedChanges(hasChanges, saveRoute.url);
    useFocusInvalid(formElement, processing);

    function change(field: 'subject' | 'body', value: string) {
        form.setData(field, value);
        form.clearErrors(field);
        result.refresh({ ...data, [field]: value, record });
    }

    function save(event: FormEvent) {
        event.preventDefault();

        if (processing) {
            return;
        }

        form.submit(saveRoute, {
            preserveScroll: true,
            // The server cuts spaces around the text.
            onSuccess: ({ props }) => {
                const saved = (props as unknown as TemplatePageProps).template;

                form.setData({ subject: saved.subject, body: saved.body });
            },
        });
    }

    return (
        <>
            <Head title={template.label} />
            <div className="space-y-4">
                <Button variant="ghost" size="sm" className="-ml-3" asChild>
                    <Link href={index()}>
                        <ArrowLeft aria-hidden="true" />
                        All templates
                    </Link>
                </Button>
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        variant="small"
                        title={template.label}
                        description={`${template.channelLabel} to the customer.`}
                    />
                    {template.hasText && !template.isActive && (
                        <Badge variant="secondary">Switched off</Badge>
                    )}
                </div>
            </div>

            <form
                ref={formElement}
                onSubmit={save}
                className="grid gap-6"
                autoComplete="off"
            >
                {isEmail && (
                    <MergeTextField
                        id="template-subject"
                        label="Subject"
                        value={data.subject}
                        onChange={(subject) => change('subject', subject)}
                        error={errors.subject}
                        mergeFields={mergeFields}
                        isReadOnly={processing}
                    />
                )}
                <MergeTextField
                    id="template-body"
                    label="Text"
                    description={
                        <>
                            {isEmail && (
                                <>
                                    For bold write <code>**important**</code>,
                                    for a link <code>[words](address)</code>; a
                                    field with a web address can be the
                                    address.{' '}
                                </>
                            )}
                            What prints when a field is empty goes inside it:{' '}
                            <code>{'{{ contact.first_name | "there" }}'}</code>
                        </>
                    }
                    value={data.body}
                    onChange={(body) => change('body', body)}
                    error={errors.body}
                    mergeFields={mergeFields}
                    isMultiline
                    isReadOnly={processing}
                />
                <div className="flex flex-wrap items-center gap-4">
                    <Button type="submit" disabled={processing}>
                        {processing && <Spinner />}
                        Save
                    </Button>
                    {hasChanges && (
                        <p className="text-sm text-muted-foreground">
                            Not saved yet
                        </p>
                    )}
                </div>
            </form>

            <TemplatePreview
                result={result}
                records={records}
                record={record}
                onRecordChange={(chosen) => {
                    setRecord(chosen);
                    result.refresh({ ...data, record: chosen });
                }}
                onRetry={() => result.refresh({ ...data, record })}
            />
        </>
    );
}
