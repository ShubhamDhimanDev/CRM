import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { BrandColourFields } from '@/components/brand/brand-colour-fields';
import { BrandImageUploads } from '@/components/brand/brand-image-uploads';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import Heading from '@/components/heading';
import { Separator } from '@/components/ui/separator';
import { Input } from '@/components/ui/input';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { describedBy } from '@/lib/form-errors';
import type { BrandSettingsValues, SettingsSectionPageProps } from '@/types';

type Props = SettingsSectionPageProps<BrandSettingsValues> & {
    /** The name used while no display name is set (`APP_NAME`). */
    fallbackName: string;
};

export default function BrandSettings({
    section,
    values,
    fallbackName,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        display_name: values.display_name ?? '',
        primary_colour: values.primary_colour,
        primary_colour_dark: values.primary_colour_dark,
        accent_colour: values.accent_colour,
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
                    id="display_name"
                    label="Display name"
                    error={form.errors.display_name}
                    description={`Shown in the app, in emails and on documents. Leave empty to use "${fallbackName}".`}
                >
                    <Input
                        id="display_name"
                        value={form.data.display_name}
                        onChange={(event) =>
                            form.setData('display_name', event.target.value)
                        }
                        maxLength={60}
                        placeholder={fallbackName}
                        aria-describedby={describedBy('display_name')}
                        aria-invalid={
                            form.errors.display_name ? true : undefined
                        }
                    />
                </FormField>

                <section className="space-y-4" aria-labelledby="brand-colours">
                    <div id="brand-colours">
                        <Heading
                            variant="small"
                            title="Colours"
                            description="Used for buttons, links and highlights."
                        />
                    </div>
                    <BrandColourFields
                        values={{
                            primary_colour: form.data.primary_colour,
                            primary_colour_dark: form.data.primary_colour_dark,
                            accent_colour: form.data.accent_colour,
                        }}
                        onChange={(key, value) =>
                            form.setData((data) => ({ ...data, [key]: value }))
                        }
                        errors={{
                            primary_colour: form.errors.primary_colour,
                            primary_colour_dark:
                                form.errors.primary_colour_dark,
                            accent_colour: form.errors.accent_colour,
                        }}
                    />
                </section>

                <SettingsFormFooter processing={form.processing} />
            </form>

            <Separator />

            {/* Each upload is its own form, so it sits outside the settings form. */}
            <section className="space-y-4" aria-labelledby="brand-images">
                <div id="brand-images">
                    <Heading
                        variant="small"
                        title="Logo and icon"
                        description="Uploads are saved straight away."
                    />
                </div>
                <BrandImageUploads />
            </section>
        </>
    );
}
