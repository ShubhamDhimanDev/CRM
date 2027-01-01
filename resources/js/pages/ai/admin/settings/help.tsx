import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type { AiSettingsValues, SettingsSectionPageProps } from '@/types';

type Props = SettingsSectionPageProps<AiSettingsValues> & {
    /** The connected AI service; null when there is none. */
    service: string | null;
    connectUrl: string | null;
};

/** What the AI service is used for (DES-0045, #70). */
export default function AiSettings({
    section,
    values,
    service,
    connectUrl,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        summaries: values.summaries,
        drafts: values.drafts,
        about_business: values.about_business ?? '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(params), { preserveScroll: true });
    }

    function option(key: 'summaries' | 'drafts', label: string, help: string) {
        return (
            <div className="grid gap-2">
                <div className="flex items-center gap-3">
                    <Switch
                        {...controlProps(key, form.errors[key])}
                        checked={form.data[key]}
                        onCheckedChange={(checked) =>
                            form.setData(key, checked)
                        }
                    />
                    <Label htmlFor={key}>{label}</Label>
                </div>
                <p
                    id={`${key}-description`}
                    className="text-sm text-muted-foreground"
                >
                    {help}
                </p>
                <InputError id={`${key}-error`} message={form.errors[key]} />
            </div>
        );
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <section
                aria-labelledby="ai-service"
                className="space-y-3 panel p-5 text-sm md:p-6"
            >
                <h3 id="ai-service" className="text-base font-medium">
                    {service
                        ? `${service} is connected`
                        : 'No AI service is connected'}
                </h3>
                {!service && (
                    <p>
                        Until one is connected, nobody sees summaries or drafts
                        and nothing is sent.
                    </p>
                )}
                <p>
                    When somebody asks for a summary, the name of the customer
                    and the notes, calls, emails and chat messages of that deal
                    are sent to the service. For a draft, only that conversation
                    is. Private email conversations are never part of a summary.
                </p>
                <p>
                    Nothing is sent without somebody asking for it, and nothing
                    reaches a customer before a person sends it.
                </p>
                <p className="font-medium">
                    This is personal data you share with another company. Say so
                    in your privacy policy.
                </p>
                {!service && connectUrl && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={connectUrl}>Go to the connections</Link>
                    </Button>
                )}
            </section>

            <form onSubmit={submit} className="space-y-6">
                {option(
                    'summaries',
                    'Summaries of deals',
                    'A button on the page of a deal. Everybody who sees the deal and may use AI help sees the last summary.',
                )}
                {option(
                    'drafts',
                    'Drafts of answers',
                    'A button where chats and emails are answered.',
                )}
                <FormField
                    id="about_business"
                    label="About your business (optional)"
                    error={form.errors.about_business}
                    description="What it should know when it writes: what you offer and where, opening hours, and how you talk to customers. Up to 3,000 characters."
                >
                    <Textarea
                        {...controlProps(
                            'about_business',
                            form.errors.about_business,
                        )}
                        value={form.data.about_business}
                        onChange={(event) =>
                            form.setData('about_business', event.target.value)
                        }
                        maxLength={3000}
                        rows={6}
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
