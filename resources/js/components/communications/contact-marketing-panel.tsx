import { useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Modules/Communications/Http/Controllers/ContactMarketingController';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

export type ContactMarketingPanelProps = {
    contactId: number;
    isAllowed: boolean;
    /** Null while the customer gets the emails. */
    since: string | null;
    /** The user who switched them off; null when the customer did. */
    by: string | null;
    canChange: boolean;
};

/** Whether the customer gets follow-up emails (DES-0025, #55). */
export function ContactMarketingPanel({
    contactId,
    isAllowed,
    since,
    by,
    canChange,
}: ContactMarketingPanelProps) {
    const form = useForm({});
    const error = Object.values<string | undefined>(form.errors)[0];

    function change(allowed: boolean) {
        form.transform(() => ({ allowed }));
        form.submit(update(contactId), { preserveScroll: true });
    }

    return (
        <div className="space-y-2 text-sm">
            <div className="flex items-center gap-3">
                <Switch
                    id="follow-up-emails"
                    checked={isAllowed}
                    onCheckedChange={change}
                    disabled={!canChange || form.processing}
                    aria-describedby="follow-up-emails-description"
                />
                <Label htmlFor="follow-up-emails">Send follow-up emails</Label>
            </div>
            <p
                id="follow-up-emails-description"
                className="text-muted-foreground"
            >
                {since === null
                    ? 'Review requests, service reminders, email sequences and win-back emails. Quotes, invoices and bookings are always sent.'
                    : `${by ?? 'The customer'} switched them off on ${new Date(since).toLocaleDateString()}. Switch them on again only when the customer asks for it.`}
            </p>
            <InputError role="alert" message={error} />
        </div>
    );
}
