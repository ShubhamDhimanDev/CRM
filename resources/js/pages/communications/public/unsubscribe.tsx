import { Head, useForm } from '@inertiajs/react';
import { unsubscribe } from '@/actions/App/Modules/Communications/Http/Controllers/MessageLinkController';
import {
    CustomerContact,
    CustomerNotice,
} from '@/components/documents/customer-document';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { BusinessContact } from '@/types';

type Props = {
    token: string;
    isUnsubscribed: boolean;
    contact: BusinessContact;
};

/** What a customer sees behind the unsubscribe link in an email or SMS. */
export default function Unsubscribe({ token, isUnsubscribed, contact }: Props) {
    const form = useForm({});

    return (
        <>
            <Head title="Unsubscribe" />

            <div className="space-y-8">
                <div role="status" className="empty:hidden">
                    {isUnsubscribed && (
                        <CustomerNotice title="You are unsubscribed">
                            We will not send you offers and follow-ups by email
                            or SMS any more. You still hear from us about what
                            you order or book.
                        </CustomerNotice>
                    )}
                </div>

                {!isUnsubscribed && (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.submit(unsubscribe(token));
                        }}
                        className="space-y-4"
                    >
                        <h1 className="text-xl font-medium">
                            Stop offers and follow-ups?
                        </h1>
                        <p>
                            We will not send you offers and follow-ups by email
                            or SMS any more. You still hear from us about what
                            you order or book.
                        </p>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            Unsubscribe
                        </Button>
                    </form>
                )}

                <CustomerContact contact={contact} />
            </div>
        </>
    );
}
