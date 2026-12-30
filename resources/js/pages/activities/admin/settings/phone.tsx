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
import { controlProps, errorWithin } from '@/lib/form-errors';
import type { PhoneSettingsValues, SettingsSectionPageProps } from '@/types';

/** One number a line, without the spaces people write. */
function numbers(text: string): string[] {
    return text
        .split('\n')
        .map((line) => line.replace(/[\s().-]/g, ''))
        .filter((line) => line !== '');
}

/** Who answers calls to the business number (DES-0034, SOW #13). */
export default function PhoneSettings({
    section,
    values,
}: SettingsSectionPageProps<PhoneSettingsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        forward_to: values.forward_to.join('\n'),
        ring_seconds: String(values.ring_seconds),
        missed_message: values.missed_message,
    });
    const numbersError = errorWithin(form.errors, 'forward_to');

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            forward_to: numbers(data.forward_to),
        }));
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <p className="text-sm text-muted-foreground">
                This works once a phone service such as Twilio is connected
                under Connections. When nobody answers, the caller becomes a
                lead, or the owner of their open deal is told.
            </p>

            <form onSubmit={submit} className="space-y-6">
                <FormField
                    id="forward_to"
                    label="Phones that ring"
                    error={
                        numbersError &&
                        'Enter up to 5 different numbers, one on each line, with + and the country code.'
                    }
                    description="One number on each line, such as +61 412 345 678. All of them ring at once. Without a number, every call counts as missed."
                >
                    <Textarea
                        {...controlProps('forward_to', numbersError)}
                        value={form.data.forward_to}
                        onChange={(event) =>
                            form.setData('forward_to', event.target.value)
                        }
                        rows={3}
                        inputMode="tel"
                    />
                </FormField>

                <FormField
                    id="ring_seconds"
                    label="Seconds to ring"
                    error={form.errors.ring_seconds}
                    description="Stay below the time after which the voicemail of these phones picks up, or a missed call counts as answered."
                >
                    <Input
                        {...controlProps(
                            'ring_seconds',
                            form.errors.ring_seconds,
                        )}
                        type="number"
                        min={5}
                        max={60}
                        value={form.data.ring_seconds}
                        onChange={(event) =>
                            form.setData('ring_seconds', event.target.value)
                        }
                        className="max-w-32"
                        required
                    />
                </FormField>

                <FormField
                    id="missed_message"
                    label="What callers hear when nobody answers"
                    error={form.errors.missed_message}
                >
                    <Textarea
                        {...controlProps(
                            'missed_message',
                            form.errors.missed_message,
                        )}
                        value={form.data.missed_message}
                        onChange={(event) =>
                            form.setData('missed_message', event.target.value)
                        }
                        maxLength={300}
                        rows={2}
                        required
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
