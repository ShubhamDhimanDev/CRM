import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { update } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ProviderAppController';
import {
    ProviderFields,
    startingValues,
} from '@/components/integrations/provider-fields';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { ProviderAppField } from '@/types';

type Props = { provider: string; fields: ProviderAppField[] };

/** The details of the client's own app; typed secrets are dropped on save. */
export function ProviderAppForm({ provider, fields }: Props) {
    const form = useForm(
        startingValues(
            fields,
            (key) => fields.find((field) => field.key === key)?.value,
        ),
    );

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(provider), {
            preserveScroll: true,
            onSuccess: () =>
                form.setData(
                    'credentials',
                    startingValues(fields, () => null).credentials,
                ),
        });
    }

    return (
        <form onSubmit={submit} className="grid gap-6" autoComplete="off">
            <ProviderFields
                fields={fields}
                values={form.data}
                errors={form.errors}
                isSecretSet={(key) =>
                    fields.some((field) => field.key === key && field.isSet)
                }
                onChange={(values) => form.setData(values)}
            />
            <div>
                <Button type="submit" disabled={form.processing}>
                    {form.processing && <Spinner />}
                    Save app details
                </Button>
            </div>
        </form>
    );
}
