import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { update } from '@/actions/App/Modules/Communications/Http/Controllers/ContactMarketingController';
import {
    destroy,
    store,
} from '@/actions/App/Modules/Communications/Http/Controllers/MarketingConsentController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { controlProps } from '@/lib/form-errors';

export type ContactMarketingPanelProps = {
    contactId: number;
    isAllowed: boolean;
    /** Null while the customer gets the emails. */
    since: string | null;
    /** The user who switched them off; null when the customer did. */
    by: string | null;
    canChange: boolean;
    hasEmail: boolean;
    /** The consent to marketing emails; null without one (DES-0033). */
    consent: {
        since: string;
        source: string;
        wording: string | null;
        by: string | null;
    } | null;
};

/** Notes how the customer agreed, which is the proof of it. */
function ConsentDialog({
    contactId,
    onClose,
    onReturnFocus,
}: {
    contactId: number;
    onClose: () => void;
    onReturnFocus: () => void;
}) {
    const form = useForm({ wording: '' });

    return (
        <FormDialog
            title="Note a consent"
            description="Only when the customer told you that they want offers and news by email. Email campaigns can write to them from then on."
            submitLabel="Save"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(store(contactId), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField
                id="consent-wording"
                label="How did they agree?"
                description="Kept as proof, with your name and the date."
                error={form.errors.wording}
            >
                <Textarea
                    {...controlProps('consent-wording', form.errors.wording)}
                    value={form.data.wording}
                    onChange={(event) =>
                        form.setData('wording', event.target.value)
                    }
                    placeholder="Asked for our offers on the phone"
                    maxLength={500}
                    required
                />
            </FormField>
        </FormDialog>
    );
}

/** Whether campaigns may write to the customer (DES-0033, #56). */
function MarketingConsent({
    contactId,
    canChange,
    hasEmail,
    consent,
}: Pick<
    ContactMarketingPanelProps,
    'contactId' | 'canChange' | 'hasEmail' | 'consent'
>) {
    const [isNoting, setIsNoting] = useState(false);
    const noteButton = useRef<HTMLButtonElement>(null);
    const form = useForm({});

    return (
        <div className="space-y-2 border-t pt-3">
            <p className="font-medium">
                {consent === null
                    ? 'Has not agreed to marketing emails'
                    : 'Agreed to marketing emails'}
            </p>
            <p className="break-words text-muted-foreground">
                {consent === null
                    ? hasEmail
                        ? 'Email campaigns leave this customer out.'
                        : 'Add an email address to note a consent.'
                    : [
                          `${consent.source}${consent.by ? ` (${consent.by})` : ''}, ${new Date(consent.since).toLocaleDateString()}`,
                          consent.wording,
                      ]
                          .filter(Boolean)
                          .join('. ')}
            </p>
            {canChange && hasEmail && consent === null && (
                <Button
                    ref={noteButton}
                    variant="outline"
                    size="sm"
                    onClick={() => setIsNoting(true)}
                >
                    Note a consent
                </Button>
            )}
            {canChange && consent !== null && (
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
                    Remove consent
                </Button>
            )}
            {isNoting && (
                <ConsentDialog
                    contactId={contactId}
                    onClose={() => setIsNoting(false)}
                    onReturnFocus={() => noteButton.current?.focus()}
                />
            )}
        </div>
    );
}

/** Whether the customer gets follow-up emails (DES-0025, #55). */
export function ContactMarketingPanel({
    contactId,
    isAllowed,
    since,
    by,
    canChange,
    hasEmail,
    consent,
}: ContactMarketingPanelProps) {
    const form = useForm({});
    const error = Object.values<string | undefined>(form.errors)[0];

    function change(allowed: boolean) {
        form.transform(() => ({ allowed }));
        form.submit(update(contactId), { preserveScroll: true });
    }

    return (
        <div className="space-y-3 text-sm">
            <div className="space-y-2">
                <div className="flex items-center gap-3">
                    <Switch
                        id="follow-up-emails"
                        checked={isAllowed}
                        onCheckedChange={change}
                        disabled={!canChange || form.processing}
                        aria-describedby="follow-up-emails-description"
                    />
                    <Label htmlFor="follow-up-emails">
                        Send follow-up emails
                    </Label>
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
            {isAllowed && (
                <MarketingConsent
                    contactId={contactId}
                    canChange={canChange}
                    hasEmail={hasEmail}
                    consent={consent}
                />
            )}
        </div>
    );
}
