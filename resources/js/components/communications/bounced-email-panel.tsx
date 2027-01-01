import { useForm } from '@inertiajs/react';
import { destroy } from '@/actions/App/Modules/Communications/Http/Controllers/BouncedEmailController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';

export type BouncedEmailPanelProps = {
    contactId: number;
    email: string;
    reason: string;
    since: string | null;
    canChange: boolean;
};

/** Emails to the address of the contact came back (DES-0039, #55). */
export function BouncedEmailPanel({
    contactId,
    email,
    reason,
    since,
    canChange,
}: BouncedEmailPanelProps) {
    const form = useForm({});
    const error = Object.values<string | undefined>(form.errors)[0];

    return (
        <div className="space-y-3 text-sm">
            <p className="break-words">
                <span className="font-medium text-destructive">
                    {`An email to ${email} came back${since === null ? '' : ` on ${new Date(since).toLocaleDateString()}`}.`}
                </span>{' '}
                {reason}
            </p>
            <p className="text-muted-foreground">
                The CRM sends no more emails there. Ask the customer for the
                right address and change it on this contact.
            </p>
            {canChange && (
                <>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={form.processing}
                        onClick={() =>
                            form.submit(destroy(contactId), {
                                preserveScroll: true,
                            })
                        }
                    >
                        The address works, allow emails again
                    </Button>
                    <InputError role="alert" message={error} />
                </>
            )}
        </div>
    );
}
