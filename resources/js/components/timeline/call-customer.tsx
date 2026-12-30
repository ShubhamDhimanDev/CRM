import { Link, useForm } from '@inertiajs/react';
import { PhoneCall } from 'lucide-react';
import { store } from '@/actions/App/Modules/Activities/Http/Controllers/PhoneCallController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { fieldError } from '@/lib/form-errors';
import { edit as editProfile } from '@/routes/profile';
import type { TimelineRecord } from '@/types';

type Props = {
    record: TimelineRecord;
    state: 'ready' | 'no_own_phone';
};

/**
 * Calls the customer through the phone service (DES-0034, #12): the user's
 * own phone rings first. The call logs itself when it is over.
 */
export function CallCustomer({ record, state }: Props) {
    const form = useForm({});

    if (state === 'no_own_phone') {
        return (
            <p className="text-sm text-muted-foreground">
                To call customers from here,{' '}
                <Link
                    href={editProfile()}
                    className="text-foreground underline underline-offset-4"
                >
                    add your phone number to your profile
                </Link>
                .
            </p>
        );
    }

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={form.processing}
                    onClick={() =>
                        form.submit(
                            store({ target: record.type, id: record.id }),
                            { preserveScroll: true },
                        )
                    }
                >
                    {form.processing ? (
                        <Spinner />
                    ) : (
                        <PhoneCall aria-hidden="true" />
                    )}
                    Call the customer
                </Button>
                <p className="text-sm text-muted-foreground">
                    Your phone rings first. The call is logged by itself.
                </p>
            </div>
            <InputError
                role="alert"
                message={fieldError(form.errors, 'call')}
            />
        </div>
    );
}
