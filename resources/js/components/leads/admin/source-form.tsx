import { useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { FormEvent } from 'react';
import {
    store,
    update,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/LeadSourceController';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { FormFieldsEditor } from '@/components/leads/admin/form-fields-editor';
import { FinderOptions } from '@/components/leads/admin/finder-options';
import type { EditedFormField } from '@/components/leads/admin/form-fields-editor';
import InputError from '@/components/input-error';
import { TagInput } from '@/components/tags/tag-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, errorWithin } from '@/lib/form-errors';
import type { FormFieldValues, LeadSourcePageProps } from '@/types';

/** What most contact forms ask, to start a new one with. */
const STARTING_FIELDS: FormFieldValues[] = [
    {
        name: 'first_name',
        target: 'contact.first_name',
        label: null,
        required: true,
    },
    { name: 'email', target: 'contact.email', label: null, required: true },
    { name: 'phone', target: 'contact.phone', label: null, required: false },
    { name: 'message', target: 'message', label: null, required: false },
];

type FormValues = {
    name: string;
    pipeline_id: string | null;
    fields: EditedFormField[];
    default_tags: string[];
    default_channel: string | null;
    captcha: boolean;
    honeypot: string;
    allowed_origins: string;
    success_url: string;
    submit_label: string;
    keep_unfinished: boolean;
    consent_text: string;
    finder: boolean;
    finder_fields: string[];
    finder_prices: boolean;
};

/** Adds a website form or changes a lead source. */
export function SourceForm({
    type,
    source,
    targets,
    pipelines,
    channels,
    finder,
    isCaptchaConnected,
    defaultHoneypot,
    defaultConsentText,
}: Omit<LeadSourcePageProps, 'website' | 'refusedLeads'>) {
    const form = useForm<FormValues>({
        name: source?.name ?? '',
        pipeline_id: source?.pipelineId ? String(source.pipelineId) : null,
        fields: (source?.fields ?? STARTING_FIELDS).map((field, index) => ({
            ...field,
            id: index + 1,
            label: field.label ?? '',
        })),
        default_tags: source?.defaultTags ?? [],
        default_channel: source?.defaultChannel ?? null,
        captcha: source?.captcha ?? false,
        honeypot: source?.honeypot ?? defaultHoneypot,
        allowed_origins: (source?.allowedOrigins ?? []).join('\n'),
        success_url: source?.successUrl ?? '',
        submit_label: source?.submitLabel ?? '',
        keep_unfinished: source?.keepUnfinished ?? false,
        consent_text: source?.consentText ?? defaultConsentText,
        finder: source?.finder ?? false,
        finder_fields: source?.finderFields ?? [],
        finder_prices: source?.finderPrices ?? false,
    });
    const { data, setData, errors, processing } = form;
    const formElement = useRef<HTMLFormElement>(null);
    const isForm = type === 'form';
    const tagsError = errorWithin(errors, 'default_tags');
    // A removed channel the source still uses stays in the list.
    const channelOptions =
        data.default_channel === null ||
        channels.some(({ value }) => value === data.default_channel)
            ? channels
            : [
                  ...channels,
                  { value: data.default_channel, label: data.default_channel },
              ];

    useEffect(() => {
        if (Object.keys(errors).length > 0) {
            formElement.current
                ?.querySelector<HTMLElement>('[aria-invalid="true"]')
                ?.focus();
        }
    }, [errors]);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((values) => ({
            ...values,
            fields: values.fields.map(({ name, target, label, required }) => ({
                name,
                target,
                label,
                required,
            })),
        }));
        form.submit(source ? update(source.id) : store(), {
            preserveScroll: true,
        });
    }

    return (
        <form
            ref={formElement}
            onSubmit={submit}
            className="space-y-8 panel p-5 md:p-6"
            autoComplete="off"
        >
            <div className="grid gap-6">
                <FormField id="source-name" label="Name" error={errors.name}>
                    <Input
                        {...controlProps('source-name', errors.name)}
                        value={data.name}
                        onChange={(event) =>
                            setData('name', event.target.value)
                        }
                        placeholder={isForm ? 'Contact page' : undefined}
                        maxLength={100}
                        required
                    />
                </FormField>
                <SelectField
                    id="source-pipeline"
                    label="New leads go to"
                    options={pipelines}
                    value={data.pipeline_id}
                    onChange={(value) => setData('pipeline_id', value)}
                    emptyLabel="The default pipeline"
                    error={errors.pipeline_id}
                />
            </div>

            {(isForm || type === 'ad_platform') && (
                <FormFieldsEditor
                    fields={data.fields}
                    targets={targets}
                    errors={errors}
                    isShown={isForm}
                    onChange={(fields) => setData('fields', fields)}
                />
            )}

            <section className="grid gap-6" aria-labelledby="source-leads">
                <h3 id="source-leads" className="font-medium">
                    Its leads
                </h3>
                <FormField
                    id="source-tags"
                    label="Tags (optional)"
                    description="Added to every lead from this source."
                    error={tagsError}
                >
                    <TagInput
                        id="source-tags"
                        value={data.default_tags}
                        onChange={(tags) => setData('default_tags', tags)}
                        error={tagsError}
                    />
                </FormField>
                <SelectField
                    id="source-channel"
                    label="Channel (optional)"
                    description="Used for a lead without campaign details or a page it came from. Otherwise the channel rules decide."
                    options={channelOptions}
                    value={data.default_channel}
                    onChange={(value) => setData('default_channel', value)}
                    emptyLabel="Let the channel rules decide"
                    error={errors.default_channel}
                />
            </section>

            {isForm && (finder.isAvailable || data.finder) && (
                <FinderOptions
                    options={finder}
                    isOn={data.finder}
                    fields={data.finder_fields}
                    showsPrices={data.finder_prices}
                    errors={errors}
                    onToggle={(isOn) => setData('finder', isOn)}
                    onFieldsChange={(fields) =>
                        setData('finder_fields', fields)
                    }
                    onPricesChange={(showsPrices) =>
                        setData('finder_prices', showsPrices)
                    }
                />
            )}

            {isForm && (
                <section
                    className="grid gap-6"
                    aria-labelledby="source-options"
                >
                    <h3 id="source-options" className="font-medium">
                        Form options
                    </h3>
                    <FormField
                        id="source-submit-label"
                        label="Text on the button (optional)"
                        error={errors.submit_label}
                    >
                        <Input
                            {...controlProps(
                                'source-submit-label',
                                errors.submit_label,
                            )}
                            value={data.submit_label}
                            onChange={(event) =>
                                setData('submit_label', event.target.value)
                            }
                            placeholder="Send"
                            maxLength={150}
                        />
                    </FormField>
                    <FormField
                        id="source-success-url"
                        label="Page to open afterwards (optional)"
                        description="Without one, visitors see a thank-you text."
                        error={errors.success_url}
                    >
                        <Input
                            {...controlProps(
                                'source-success-url',
                                errors.success_url,
                            )}
                            type="url"
                            value={data.success_url}
                            onChange={(event) =>
                                setData('success_url', event.target.value)
                            }
                            placeholder="https://www.example.com/thank-you"
                        />
                    </FormField>
                    <FormField
                        id="source-origins"
                        label="Websites that may use the form (optional)"
                        description="One on each line, such as https://www.example.com. Without any, every website may."
                        error={errors.allowed_origins}
                    >
                        <Textarea
                            {...controlProps(
                                'source-origins',
                                errors.allowed_origins,
                            )}
                            value={data.allowed_origins}
                            onChange={(event) =>
                                setData('allowed_origins', event.target.value)
                            }
                            spellCheck={false}
                        />
                    </FormField>
                    <div className="grid gap-2">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                {...controlProps(
                                    'source-captcha',
                                    errors.captcha,
                                )}
                                checked={data.captcha}
                                onCheckedChange={(checked) =>
                                    setData('captcha', checked === true)
                                }
                            />
                            Ask visitors to pass a captcha
                        </label>
                        <p
                            id="source-captcha-description"
                            className="text-sm text-muted-foreground"
                        >
                            {isCaptchaConnected
                                ? 'It keeps bots out. Your own form on the website must show the captcha too.'
                                : 'No captcha is connected yet, so the form works without one. Connect Turnstile or reCAPTCHA under Integrations.'}
                        </p>
                    </div>
                    <div className="grid gap-2">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                {...controlProps(
                                    'source-keep-unfinished',
                                    errors.keep_unfinished,
                                )}
                                checked={data.keep_unfinished}
                                onCheckedChange={(checked) =>
                                    setData('keep_unfinished', checked === true)
                                }
                            />
                            Make a lead of a form the visitor did not finish
                        </label>
                        <p
                            id="source-keep-unfinished-description"
                            className="text-sm text-muted-foreground"
                        >
                            The form then shows a box that visitors can tick.
                            Only when they do, and typed an email address or
                            phone number, what they typed becomes a lead 30
                            minutes after they left. Works with the code for the
                            website, not with your own form or a captcha. Say so
                            in your privacy notice too.
                        </p>
                        <InputError
                            id="source-keep-unfinished-error"
                            message={errors.keep_unfinished}
                        />
                    </div>
                    {data.keep_unfinished && (
                        <FormField
                            id="source-consent-text"
                            label="Text next to the box"
                            description="It has to say that you keep what was typed and what you do with it."
                            error={errors.consent_text}
                        >
                            <Textarea
                                {...controlProps(
                                    'source-consent-text',
                                    errors.consent_text,
                                )}
                                value={data.consent_text}
                                onChange={(event) =>
                                    setData('consent_text', event.target.value)
                                }
                                maxLength={500}
                                placeholder={defaultConsentText}
                            />
                        </FormField>
                    )}
                    <FormField
                        id="source-honeypot"
                        label="Hidden field that catches bots"
                        description="People never see it; whatever fills it in is refused as spam. Add a hidden field with this name to your own form."
                        error={errors.honeypot}
                    >
                        <Input
                            {...controlProps(
                                'source-honeypot',
                                errors.honeypot,
                            )}
                            value={data.honeypot}
                            onChange={(event) =>
                                setData('honeypot', event.target.value)
                            }
                            maxLength={64}
                            spellCheck={false}
                        />
                    </FormField>
                </section>
            )}

            <div className="flex items-center gap-4 border-t pt-6">
                <Button type="submit" disabled={processing}>
                    {processing && <Spinner />}
                    {source ? 'Save' : 'Add form'}
                </Button>
            </div>
        </form>
    );
}
