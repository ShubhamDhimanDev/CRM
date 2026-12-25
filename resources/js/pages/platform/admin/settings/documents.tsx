import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import sampleDocument from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SampleDocumentController';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type {
    DocumentSettingsValues,
    ListOption,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<DocumentSettingsValues> & {
    paperSizes: ListOption[];
    /** The size used while none is chosen. */
    usualPaperSize: string;
};

/** The layout of PDF documents (DES-0009 "PDF documents"). */
export default function DocumentSettings({
    section,
    values,
    paperSizes,
    usualPaperSize,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        paper_size: values.paper_size,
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
                <SelectField
                    id="paper_size"
                    label="Paper size"
                    description="Automatic uses the usual size of your region."
                    options={paperSizes}
                    emptyLabel={`Automatic (${usualPaperSize})`}
                    value={form.data.paper_size}
                    onChange={(value) => form.setData('paper_size', value)}
                    error={form.errors.paper_size}
                />

                <FormField
                    id="footer_text"
                    label="Footer"
                    error={form.errors.footer_text}
                    description="Printed in small text at the bottom of every page, up to 300 characters."
                >
                    <Textarea
                        {...controlProps(
                            'footer_text',
                            form.errors.footer_text,
                        )}
                        value={form.data.footer_text}
                        onChange={(event) =>
                            form.setData('footer_text', event.target.value)
                        }
                        maxLength={300}
                        rows={3}
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>

            <section
                aria-labelledby="sample-heading"
                className="space-y-3 rounded-lg border p-4"
            >
                <h2 id="sample-heading" className="text-sm font-medium">
                    Sample PDF
                </h2>
                <p className="text-sm text-muted-foreground">
                    See how your documents look with your logo, colours and
                    business details. The sample uses the saved settings, so
                    save your changes first. Invoices that were already issued
                    keep the PDF they have.
                </p>
                <Button variant="outline" asChild>
                    <a
                        href={sampleDocument.url()}
                        target="_blank"
                        rel="noreferrer"
                    >
                        Open sample PDF
                        <span className="sr-only"> (opens in a new tab)</span>
                    </a>
                </Button>
            </section>
        </>
    );
}
