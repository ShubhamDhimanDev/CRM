import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { accept } from '@/actions/App/Modules/Quotes/Http/Controllers/PublicQuoteController';
import { FormField } from '@/components/admin/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { CustomerQuote } from '@/types';

/** The same as `AcceptQuote::NAME_MAX`. */
const NAME_MAX = 255;

type Props = {
    token: string;
    quote: CustomerQuote;
    /** The quote was accepted, or can no longer be. */
    onSettled: () => void;
};

/** The customer types a name and confirms, and with that accepts the quote. */
export function AcceptQuoteForm({ token, quote, onSettled }: Props) {
    const form = useForm({ name: '', confirmed: false });
    const nameError = fieldError(form.errors, 'name');
    const confirmedError = fieldError(form.errors, 'confirmed');
    const quoteError = fieldError(form.errors, 'quote');

    function handleSubmit(event: FormEvent) {
        event.preventDefault();

        form.submit(accept(token), {
            preserveScroll: 'errors',
            onSuccess: onSettled,
            onError: (errors) => {
                const id = errors.name
                    ? 'accept-name'
                    : errors.confirmed
                      ? 'accept-confirmed'
                      : null;

                if (id) {
                    document.getElementById(id)?.focus();
                } else {
                    onSettled();
                }
            },
        });
    }

    return (
        <section
            aria-labelledby="accept-quote"
            className="space-y-4 rounded-lg border p-4 sm:p-6"
        >
            <h2 id="accept-quote" className="text-lg font-medium">
                Accept this quote
            </h2>

            <form noValidate onSubmit={handleSubmit} className="space-y-4">
                <FormField id="accept-name" label="Your name" error={nameError}>
                    <Input
                        {...controlProps('accept-name', nameError)}
                        name="name"
                        autoComplete="name"
                        required
                        maxLength={NAME_MAX}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </FormField>

                <div className="grid gap-2">
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="accept-confirmed"
                            className="mt-0.5"
                            aria-required
                            aria-invalid={confirmedError ? true : undefined}
                            aria-describedby="accept-confirmed-error"
                            checked={form.data.confirmed}
                            onCheckedChange={(checked) =>
                                form.setData('confirmed', checked === true)
                            }
                        />
                        <Label
                            htmlFor="accept-confirmed"
                            className="block min-w-0 leading-normal break-words"
                        >
                            I accept quote {quote.number} for{' '}
                            {quote.totals.total}
                            {quote.terms && ' and its terms'}.
                        </Label>
                    </div>
                    <InputError
                        id="accept-confirmed-error"
                        message={confirmedError}
                    />
                </div>

                <InputError role="alert" message={quoteError} />

                <Button
                    type="submit"
                    className="w-full sm:w-auto"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    Accept quote
                </Button>
            </form>
        </section>
    );
}
