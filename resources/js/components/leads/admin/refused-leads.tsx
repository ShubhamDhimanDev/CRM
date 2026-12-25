import { useForm } from '@inertiajs/react';
import { takeInRefused } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/LeadSourceController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { fieldError } from '@/lib/form-errors';

type Props = { source: { id: number; isActive: boolean }; count: number };

/** The leads that came while an ad platform's form was off. */
export function RefusedLeads({ source, count }: Props) {
    const form = useForm({});

    return (
        <section
            className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-start sm:justify-between"
            aria-labelledby="refused-leads"
        >
            <div className="space-y-1">
                <h3 id="refused-leads" className="font-medium">
                    {count === 1
                        ? '1 lead came while this form was off'
                        : `${count} leads came while this form was off`}
                </h3>
                <p className="text-sm text-muted-foreground">
                    {source.isActive
                        ? 'Take them in to make deals of them, with the fields as saved below.'
                        : 'Check the fields below and switch the form on; then you can take them in. They are kept for 30 days.'}
                </p>
                <InputError
                    role="alert"
                    message={fieldError(form.errors, 'source')}
                />
            </div>
            {source.isActive && (
                <Button
                    size="sm"
                    disabled={form.processing}
                    onClick={() =>
                        form.submit(takeInRefused(source.id), {
                            preserveScroll: true,
                        })
                    }
                >
                    {form.processing && <Spinner />}
                    Take in
                </Button>
            )}
        </section>
    );
}
