import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    create,
    index,
    preview as previewRoute,
    remove,
    show,
    store,
    test,
    update,
} from '@/actions/App/Modules/Communications/Http/Controllers/Admin/EmailCampaignController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { FormField } from '@/components/admin/form-field';
import { CampaignAudience } from '@/components/communications/admin/campaign-audience';
import { MergeTextField } from '@/components/communications/admin/merge-text-field';
import { SendCampaignDialog } from '@/components/communications/admin/send-campaign-dialog';
import { TemplatePreview } from '@/components/communications/admin/template-preview';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useCampaignAudience } from '@/hooks/use-campaign-audience';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import { useTemplatePreview } from '@/hooks/use-template-preview';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { controlProps, errorWithin, fieldError } from '@/lib/form-errors';
import { filterQuery } from '@/lib/list-state';
import { smsLength } from '@/lib/sms-segments';
import { index as adminIndex } from '@/routes/admin';
import type {
    ActiveListFilter,
    BreadcrumbItem,
    CampaignPageProps,
    MessageChannel,
} from '@/types';

const FIRST_TEXTS: Record<MessageChannel, string> = {
    email: 'Hi {{ contact.first_name | "there" }},\n\n\n\nKind regards,\n{{ brand.name }}',
    sms: 'Hi {{ contact.first_name | "there" }}, ',
};

type CampaignForm = {
    channel: MessageChannel;
    name: string;
    subject: string;
    body: string;
    filters: ActiveListFilter[];
};

/** Writes a campaign and chooses who gets it (DES-0033, DES-0034, #56). */
export default function CampaignAdmin({
    channel,
    canSend,
    campaign,
    audience: savedAudience,
    hasBrokenFilters,
    mergeFields,
    preview,
    testAddress,
    timezone,
    emailsPerHour,
}: CampaignPageProps) {
    const isSms = channel === 'sms';
    const saveRoute = campaign === null ? store() : update(campaign.id);
    const title =
        campaign?.name ?? (isSms ? 'New SMS campaign' : 'New campaign');
    const form = useForm<CampaignForm>({
        channel,
        name: campaign?.name ?? '',
        subject: campaign?.subject ?? '',
        body: campaign?.body ?? FIRST_TEXTS[channel],
        filters: savedAudience.active,
    });
    const { data, processing } = form;
    const testForm = useForm({});
    const formElement = useRef<HTMLFormElement>(null);
    const sendButton = useRef<HTMLButtonElement>(null);
    const removeButton = useRef<HTMLButtonElement>(null);
    const [dialog, setDialog] = useState<'send' | 'remove' | null>(null);
    const result = useTemplatePreview(preview, previewRoute(), { channel });
    const { audience, status, count } = useCampaignAudience(
        savedAudience,
        channel,
    );

    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Admin', href: adminIndex() },
            { title: 'Campaigns', href: index() },
            {
                title,
                href:
                    campaign === null
                        ? create({ query: { channel } })
                        : show(campaign.id),
            },
        ],
    });
    useUnsavedChanges(form.isDirty, saveRoute.url);
    useFocusInvalid(formElement, processing);

    function changeText(change: { subject?: string; body?: string }) {
        const text = { subject: data.subject, body: data.body, ...change };

        form.setData({ ...data, ...text });
        result.refresh({ ...text, record: null });
    }

    function changeFilters(filters: ActiveListFilter[]) {
        form.setData('filters', filters);
        count(filters);
    }

    function save(event: FormEvent) {
        event.preventDefault();

        // Applying a filter submits the small form inside this one.
        if (processing || event.target !== event.currentTarget) {
            return;
        }

        form.transform((values) => ({
            ...values,
            filters: values.filters.map(filterQuery),
        }));
        form.submit(saveRoute, {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        });
    }

    const isUnsaved = campaign === null || form.isDirty || hasBrokenFilters;

    return (
        <>
            <Head title={title} />
            <div className="space-y-4">
                <Button variant="ghost" size="sm" className="-ml-3" asChild>
                    <Link href={index()}>
                        <ArrowLeft aria-hidden="true" />
                        All campaigns
                    </Link>
                </Button>
                <Heading
                    variant="small"
                    title={title}
                    description={
                        isSms
                            ? 'Every SMS ends with the name of your business and how to opt out.'
                            : 'Every email ends with the details of your business and a link to unsubscribe.'
                    }
                />
            </div>

            {!canSend && (
                <Alert>
                    <AlertDescription>
                        No SMS service is connected. You can write the campaign
                        now and send it once one is connected.
                    </AlertDescription>
                </Alert>
            )}

            {hasBrokenFilters && (
                <Alert variant="destructive">
                    <AlertDescription>
                        A filter of this campaign no longer works, for example
                        because its tag was deleted. The filters were taken out:
                        choose who gets it again, then save.
                    </AlertDescription>
                </Alert>
            )}

            <form
                ref={formElement}
                onSubmit={save}
                className="grid gap-6"
                autoComplete="off"
            >
                <FormField
                    id="name"
                    label="Name"
                    description="Only your team sees it."
                    error={form.errors.name}
                >
                    <Input
                        {...controlProps('name', form.errors.name)}
                        value={data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        placeholder="Winter offer"
                        maxLength={100}
                        readOnly={processing}
                        required
                    />
                </FormField>
                <CampaignAudience
                    channel={channel}
                    definitions={audience.filters}
                    active={data.filters}
                    counts={audience.counts}
                    status={status}
                    error={errorWithin(form.errors, 'filters')}
                    onChange={changeFilters}
                    onRetry={() => count(data.filters)}
                />
                {!isSms && (
                    <MergeTextField
                        id="subject"
                        label="Subject"
                        value={data.subject}
                        onChange={(subject) => changeText({ subject })}
                        error={form.errors.subject ?? result.errors.subject}
                        mergeFields={mergeFields}
                        isReadOnly={processing}
                    />
                )}
                <MergeTextField
                    id="body"
                    label="Text"
                    description={
                        isSms ? (
                            <>
                                Keep it short: the preview shows how many SMS it
                                takes. What prints when a field is empty goes
                                inside it:{' '}
                                <code>
                                    {'{{ contact.first_name | "there" }}'}
                                </code>
                            </>
                        ) : (
                            <>
                                For bold write <code>**important**</code>, for a
                                link <code>[words](address)</code>. What prints
                                when a field is empty goes inside it:{' '}
                                <code>
                                    {'{{ contact.first_name | "there" }}'}
                                </code>
                            </>
                        )
                    }
                    value={data.body}
                    onChange={(body) => changeText({ body })}
                    error={form.errors.body ?? result.errors.body}
                    mergeFields={mergeFields}
                    isMultiline
                    isReadOnly={processing}
                />
                <InputError
                    role="alert"
                    message={
                        fieldError(form.errors, 'campaign') ??
                        fieldError(testForm.errors, 'campaign')
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        type="submit"
                        variant={isUnsaved ? 'default' : 'outline'}
                        disabled={processing}
                    >
                        {processing && <Spinner />}
                        Save
                    </Button>
                    {campaign !== null && (
                        <>
                            <Button
                                ref={sendButton}
                                type="button"
                                variant={isUnsaved ? 'outline' : 'default'}
                                onClick={() => setDialog('send')}
                                disabled={
                                    isUnsaved ||
                                    !canSend ||
                                    processing ||
                                    audience.counts.recipients === 0
                                }
                            >
                                Send…
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    testForm.submit(test(campaign.id), {
                                        preserveScroll: true,
                                    })
                                }
                                disabled={
                                    isUnsaved ||
                                    !canSend ||
                                    testAddress === null ||
                                    testForm.processing
                                }
                                title={
                                    testAddress === null
                                        ? 'First add your phone number to your profile'
                                        : `Goes to ${testAddress}`
                                }
                            >
                                {testForm.processing && <Spinner />}
                                Send me a test
                            </Button>
                            <Button
                                ref={removeButton}
                                type="button"
                                variant="ghost"
                                onClick={() => setDialog('remove')}
                                disabled={processing}
                            >
                                Delete
                            </Button>
                        </>
                    )}
                    {form.isDirty && (
                        <p className="text-sm text-muted-foreground">
                            {campaign === null
                                ? 'Not saved yet'
                                : 'Save before you send it'}
                        </p>
                    )}
                </div>
            </form>

            <TemplatePreview
                result={result}
                records={[]}
                record={null}
                onRecordChange={() => undefined}
                onRetry={() => changeText({})}
            />

            {campaign !== null && dialog === 'send' && (
                <SendCampaignDialog
                    campaign={campaign}
                    channel={channel}
                    parts={
                        isSms
                            ? smsLength(result.preview?.text ?? '').segments
                            : 1
                    }
                    recipients={audience.counts.recipients}
                    emailsPerHour={emailsPerHour}
                    timezone={timezone}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => sendButton.current?.focus()}
                />
            )}
            {campaign !== null && dialog === 'remove' && (
                <ConfirmActionDialog
                    title={`Delete ${campaign.name}?`}
                    description="Nothing was sent yet. The text cannot be restored."
                    submitLabel="Delete"
                    action={remove(campaign.id)}
                    errorKey="campaign"
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => removeButton.current?.focus()}
                />
            )}
        </>
    );
}
