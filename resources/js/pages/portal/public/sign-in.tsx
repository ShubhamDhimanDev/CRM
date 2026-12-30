import { Head, useForm } from '@inertiajs/react';
import { store } from '@/actions/App/Modules/Portal/Http/Controllers/PortalSignInController';
import {
    CustomerContact,
    CustomerNotice,
} from '@/components/documents/customer-document';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { BusinessContact } from '@/types';

type Props = {
    /** The address a link was just asked for. */
    sentTo: string | null;
    /** How long a link works. */
    minutes: number;
    contact: BusinessContact;
};

/** Where a customer asks for a sign-in link (DES-0031). */
export default function PortalSignIn({ sentTo, minutes, contact }: Props) {
    const form = useForm({ email: '' });

    return (
        <>
            <Head title="Sign in" />

            <div className="space-y-8">
                <div className="space-y-2">
                    <h1 className="text-display text-4xl">Your account</h1>
                    <p className="text-muted-foreground">
                        See your quotes, invoices and bookings. We send a
                        sign-in link to your email address, so you need no
                        password.
                    </p>
                </div>

                <div role="status" className="empty:hidden">
                    {sentTo && (
                        <CustomerNotice title="Check your email">
                            If we know {sentTo}, a sign-in link is on its way.
                            It works for {minutes} minutes. Nothing there? Look
                            in your spam folder, and use the address we send
                            your quotes and invoices to.
                        </CustomerNotice>
                    )}
                </div>

                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(store(), { onSuccess: () => form.reset() });
                    }}
                    className="max-w-md space-y-4"
                >
                    <div className="space-y-2">
                        <Label htmlFor="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            autoComplete="email"
                            required
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                            aria-invalid={form.errors.email ? true : undefined}
                            aria-describedby="email-error"
                        />
                        <InputError
                            id="email-error"
                            message={form.errors.email}
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {sentTo ? 'Send another link' : 'Email me a link'}
                    </Button>
                </form>

                <CustomerContact contact={contact} />
            </div>
        </>
    );
}
