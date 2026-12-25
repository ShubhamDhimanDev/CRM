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
import { controlProps } from '@/lib/form-errors';
import type { QuoteDefaultsValues, SettingsSectionPageProps } from '@/types';

/** What a new quote starts with (DES-0009, group `quotes.defaults`). */
export default function QuoteDefaults({
    section,
    values,
}: SettingsSectionPageProps<QuoteDefaultsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        valid_days: String(values.valid_days),
        intro: values.intro ?? '',
        terms: values.terms ?? '',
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
                    id="valid_days"
                    label="Days a quote is valid"
                    error={form.errors.valid_days}
                    description="Counted from the day the quote is sent. After that the customer can no longer accept it."
                >
                    <Input
                        {...controlProps('valid_days', form.errors.valid_days)}
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={365}
                        value={form.data.valid_days}
                        onChange={(event) =>
                            form.setData('valid_days', event.target.value)
                        }
                        className="max-w-32"
                        required
                    />
                </FormField>

                <FormField
                    id="intro"
                    label="Introduction"
                    error={form.errors.intro}
                    description="Printed above the lines of the quote. It can be changed on each quote."
                >
                    <Textarea
                        {...controlProps('intro', form.errors.intro)}
                        value={form.data.intro}
                        onChange={(event) =>
                            form.setData('intro', event.target.value)
                        }
                        maxLength={5000}
                        rows={4}
                    />
                </FormField>

                <FormField
                    id="terms"
                    label="Terms"
                    error={form.errors.terms}
                    description="Printed below the totals. New texts apply to new quotes only; quotes you already have keep theirs."
                >
                    <Textarea
                        {...controlProps('terms', form.errors.terms)}
                        value={form.data.terms}
                        onChange={(event) =>
                            form.setData('terms', event.target.value)
                        }
                        maxLength={5000}
                        rows={8}
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
