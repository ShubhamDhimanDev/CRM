import { useForm } from '@inertiajs/react';
import { store } from '@/actions/App/Modules/Portal/Http/Controllers/PortalEmailApprovalController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';

export type EmailHoldPanelProps = {
    contactId: number;
    email: string;
    /** Who changed the address; null for an import or a former user. */
    by: string | null;
    since: string | null;
    canApprove: boolean;
};

/** A new address that does not open the customer portal yet (DES-0031 P13). */
export function EmailHoldPanel({
    contactId,
    email,
    by,
    since,
    canApprove,
}: EmailHoldPanelProps) {
    const form = useForm({ email });

    function approve() {
        form.transform(() => ({ email }));
        form.submit(store(contactId), { preserveScroll: true });
    }

    return (
        <div className="space-y-3 text-sm">
            <p className="font-medium">
                The portal is closed for the new email address
            </p>
            <p className="break-words text-muted-foreground">
                {`${by === null ? 'The address was changed' : `${by} changed the address`} to ${email}${since === null ? '' : ` on ${new Date(since).toLocaleDateString()}`}. Whoever reads that mailbox could see this customer's quotes, invoices and bookings.`}
            </p>
            {canApprove ? (
                <>
                    <p className="text-muted-foreground">
                        Approve it only when you know that the address belongs
                        to the customer.
                    </p>
                    <Button
                        size="sm"
                        disabled={form.processing}
                        onClick={approve}
                    >
                        Approve address
                    </Button>
                    <InputError role="alert" message={form.errors.email} />
                </>
            ) : (
                <p className="text-muted-foreground">
                    Ask someone who can see all of them to approve it here.
                </p>
            )}
        </div>
    );
}
