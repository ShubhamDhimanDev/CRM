import { Head, Link, useForm } from '@inertiajs/react';
import {
    create,
    enter,
} from '@/actions/App/Modules/Portal/Http/Controllers/PortalSignInController';
import { CustomerContact } from '@/components/documents/customer-document';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { BusinessContact } from '@/types';

type Props = {
    token: string;
    /** Not used and not too old. */
    isUsable: boolean;
    contact: BusinessContact;
};

/** Behind the link in the sign-in email. */
export default function PortalEnter({ token, isUsable, contact }: Props) {
    const form = useForm({});

    return (
        <>
            <Head title="Sign in" />

            <div className="space-y-8">
                {isUsable ? (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.submit(enter(token));
                        }}
                        className="space-y-4"
                    >
                        <h1 className="text-display text-4xl">Your account</h1>
                        <p>
                            One more click to see your quotes, invoices and
                            bookings.
                        </p>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            Sign in
                        </Button>
                    </form>
                ) : (
                    <div className="space-y-4">
                        <h1 className="text-display text-4xl">
                            This link does not work any more
                        </h1>
                        <p>
                            A sign-in link works once and for a short time. You
                            can get a new one.
                        </p>
                        <Button asChild>
                            <Link href={create()}>Get a new link</Link>
                        </Button>
                    </div>
                )}

                <CustomerContact contact={contact} />
            </div>
        </>
    );
}
