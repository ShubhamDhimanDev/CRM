import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { describedBy } from '@/lib/form-errors';
import type { EmailSettingsValues, SettingsSectionPageProps } from '@/types';

type Props = SettingsSectionPageProps<EmailSettingsValues> & {
    /** The sender name used while no own name is set. */
    brandName: string;
};

export default function EmailSettings({ section, values, brandName }: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        from_name: values.from_name ?? '',
        reply_to: values.reply_to ?? '',
        footer_text: values.footer_text ?? '',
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
                    id="from_name"
                    label="Sender name"
                    error={form.errors.from_name}
                    description={`Leave empty to use the brand name, "${brandName}". The sender address is set on the server.`}
                >
                    <Input
                        id="from_name"
                        value={form.data.from_name}
                        onChange={(event) =>
                            form.setData('from_name', event.target.value)
                        }
                        maxLength={100}
                        placeholder={brandName}
                        aria-describedby={describedBy('from_name')}
                        aria-invalid={form.errors.from_name ? true : undefined}
                    />
                </FormField>

                <FormField
                    id="reply_to"
                    label="Reply-to address"
                    error={form.errors.reply_to}
                    description="Where customer replies go. Leave empty to reply to the sender address."
                >
                    <Input
                        id="reply_to"
                        type="email"
                        value={form.data.reply_to}
                        onChange={(event) =>
                            form.setData('reply_to', event.target.value)
                        }
                        maxLength={254}
                        autoComplete="email"
                        aria-describedby={describedBy('reply_to')}
                        aria-invalid={form.errors.reply_to ? true : undefined}
                    />
                </FormField>

                <FormField
                    id="footer_text"
                    label="Email footer"
                    error={form.errors.footer_text}
                    description="Plain text added to the bottom of every email."
                >
                    <Textarea
                        id="footer_text"
                        value={form.data.footer_text}
                        onChange={(event) =>
                            form.setData('footer_text', event.target.value)
                        }
                        maxLength={1000}
                        rows={4}
                        aria-describedby={describedBy('footer_text')}
                        aria-invalid={
                            form.errors.footer_text ? true : undefined
                        }
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
