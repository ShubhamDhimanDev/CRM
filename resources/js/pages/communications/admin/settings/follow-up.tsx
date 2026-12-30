import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type { FollowUpSettingsValues, SettingsSectionPageProps } from '@/types';

/** Reviews, open tracking and the pace of campaigns (DES-0025, DES-0033). */
export default function FollowUpSettings({
    section,
    values,
}: SettingsSectionPageProps<FollowUpSettingsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        review_url: values.review_url ?? '',
        review_interval_days: String(values.review_interval_days),
        track_opens: values.track_opens,
        campaign_emails_per_hour: String(values.campaign_emails_per_hour),
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <FormField
                    id="review_url"
                    label="Review link"
                    error={form.errors.review_url}
                    description="The page where customers write a review, for example the link from your Google Business Profile. Nobody is asked for a review while this is empty."
                >
                    <Input
                        {...controlProps('review_url', form.errors.review_url)}
                        type="url"
                        placeholder="https://"
                        value={form.data.review_url}
                        onChange={(event) =>
                            form.setData('review_url', event.target.value)
                        }
                    />
                </FormField>

                <FormField
                    id="review_interval_days"
                    label="Days before the same customer is asked again"
                    error={form.errors.review_interval_days}
                    description="0 asks after every job."
                >
                    <Input
                        {...controlProps(
                            'review_interval_days',
                            form.errors.review_interval_days,
                        )}
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={3650}
                        value={form.data.review_interval_days}
                        onChange={(event) =>
                            form.setData(
                                'review_interval_days',
                                event.target.value,
                            )
                        }
                        className="max-w-32"
                        required
                    />
                </FormField>

                <div className="grid gap-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            {...controlProps(
                                'track_opens',
                                form.errors.track_opens,
                            )}
                            checked={form.data.track_opens}
                            onCheckedChange={(checked) =>
                                form.setData('track_opens', checked)
                            }
                        />
                        <Label htmlFor="track_opens">
                            Note when a customer opens an email
                        </Label>
                    </div>
                    <p
                        id="track_opens-description"
                        className="text-sm text-muted-foreground"
                    >
                        A hidden picture in the email tells the CRM. It is a
                        hint, not proof: some mail apps load the picture by
                        themselves, and others never do.
                    </p>
                    <InputError
                        id="track_opens-error"
                        message={form.errors.track_opens}
                    />
                </div>

                <FormField
                    id="campaign_emails_per_hour"
                    label="Campaign messages per hour"
                    error={form.errors.campaign_emails_per_hour}
                    description="How fast campaigns go out, all of them together, by email and SMS. Stay below the limits of your providers."
                >
                    <Input
                        {...controlProps(
                            'campaign_emails_per_hour',
                            form.errors.campaign_emails_per_hour,
                        )}
                        type="number"
                        inputMode="numeric"
                        min={10}
                        max={3600}
                        value={form.data.campaign_emails_per_hour}
                        onChange={(event) =>
                            form.setData(
                                'campaign_emails_per_hour',
                                event.target.value,
                            )
                        }
                        className="max-w-32"
                        required
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
