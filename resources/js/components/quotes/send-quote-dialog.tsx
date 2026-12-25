import { useForm } from '@inertiajs/react';
import {
    resend,
    send,
} from '@/actions/App/Modules/Quotes/Http/Controllers/QuoteDeliveryController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { QuoteDetails } from '@/types';

/** The same as `EmailQuote::NOTE_MAX`. */
const MESSAGE_MAX = 2000;

type Props = {
    quote: QuoteDetails;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Sends a draft, or emails a sent quote once more. */
export function SendQuoteDialog({ quote, onClose, onReturnFocus }: Props) {
    const form = useForm({ message: '' });
    const isDraft = quote.status === 'draft';
    const { displayName, email } = quote.contact;
    const { revisedFrom } = quote;
    const replaces =
        isDraft &&
        revisedFrom &&
        ['sent', 'expired'].includes(revisedFrom.status)
            ? revisedFrom.number
            : null;
    const messageError = fieldError(form.errors, 'message');

    return (
        <FormDialog
            title={
                isDraft
                    ? `Send quote ${quote.number}`
                    : `Send ${quote.number} again`
            }
            description={
                isDraft
                    ? 'After sending, the quote cannot be changed. For changes you make a new version.'
                    : 'The customer gets the same PDF and the same link.'
            }
            submitLabel={isDraft ? 'Send quote' : 'Send again'}
            isProcessing={form.processing}
            error={
                fieldError(form.errors, 'quote') ??
                fieldError(form.errors, 'deal') ??
                fieldError(form.errors, 'lines')
            }
            onSubmit={() =>
                form.submit((isDraft ? send : resend)(quote.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <dl className="text-sm">
                <dt className="text-muted-foreground">To</dt>
                <dd className="break-words">
                    {displayName}
                    {email && (
                        <span className="break-all"> &lt;{email}&gt;</span>
                    )}
                </dd>
            </dl>

            {replaces && (
                <p className="text-sm">
                    It replaces quote {replaces}, whose link stops working.
                </p>
            )}

            {email ? (
                <FormField
                    id="quote-message"
                    label="Message"
                    description="Optional; it comes above the standard text of the email."
                    error={messageError}
                >
                    <Textarea
                        {...controlProps('quote-message', messageError)}
                        maxLength={MESSAGE_MAX}
                        value={form.data.message}
                        onChange={(event) =>
                            form.setData('message', event.target.value)
                        }
                    />
                </FormField>
            ) : (
                <p className="rounded-md border border-dashed p-3 text-sm">
                    <span className="font-medium">
                        This contact has no email address, so no email goes out.
                    </span>{' '}
                    {isDraft
                        ? 'The quote still counts as sent, and you can give the customer the PDF yourself.'
                        : 'Add an address to the contact first.'}
                </p>
            )}
        </FormDialog>
    );
}
