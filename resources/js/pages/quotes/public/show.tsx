import { Head } from '@inertiajs/react';
import { useRef } from 'react';
import { pdf } from '@/actions/App/Modules/Quotes/Http/Controllers/PublicQuoteController';
import {
    CustomerContact,
    CustomerDocumentHeader,
    CustomerDocumentLines,
    CustomerNotice,
    CustomerText,
    LabelledTexts,
} from '@/components/documents/customer-document';
import { AcceptQuoteForm } from '@/components/quotes/accept-quote-form';
import type { CustomerQuote, PublicQuotePageProps } from '@/types';

/** Where the quote stands, in the words a customer needs. */
function stateNotice({ state, accepted, validUntil }: CustomerQuote): {
    title: string;
    text: string;
} | null {
    switch (state) {
        case 'sent':
            return null;
        case 'accepted':
            return {
                title: 'This quote is accepted',
                text: accepted
                    ? `Accepted by ${accepted.name} on ${accepted.at}. Thank you, we will be in touch.`
                    : 'Thank you, we will be in touch.',
            };
        case 'expired':
            return {
                title: 'This quote has expired',
                text: `It was valid until ${validUntil} and can no longer be accepted. Please contact us for a new one.`,
            };
        default:
            return {
                title: 'This quote can no longer be accepted',
                text: 'Please contact us for a new one.',
            };
    }
}

/** What a customer sees behind the link in the email with the quote. */
export default function PublicQuoteShow({
    token,
    quote,
    contact,
    isStaff,
}: PublicQuotePageProps) {
    const noticeRef = useRef<HTMLDivElement>(null);
    const notice = stateNotice(quote);
    const canBeAccepted = quote.state === 'sent';

    return (
        <>
            <Head title={`Quote ${quote.number}`} />

            <div className="space-y-8">
                <div
                    ref={noticeRef}
                    role="status"
                    tabIndex={-1}
                    className="outline-none empty:hidden"
                >
                    {notice && (
                        <CustomerNotice title={notice.title}>
                            {notice.text}
                        </CustomerNotice>
                    )}
                </div>

                <CustomerDocumentHeader
                    heading={`Quote ${quote.number}`}
                    title={quote.title}
                    customerName={quote.customerName}
                    pdfUrl={quote.hasPdf ? pdf.url(token) : null}
                />

                <LabelledTexts items={[...quote.dates, ...quote.details]} />

                {quote.intro && (
                    <p className="break-words whitespace-pre-line">
                        {quote.intro}
                    </p>
                )}

                <CustomerDocumentLines document={quote} />

                {quote.terms && (
                    <CustomerText
                        id="quote-terms"
                        title="Terms"
                        text={quote.terms}
                    />
                )}

                {canBeAccepted && !isStaff && (
                    <AcceptQuoteForm
                        token={token}
                        quote={quote}
                        onSettled={() => noticeRef.current?.focus()}
                    />
                )}
                {canBeAccepted && isStaff && (
                    <CustomerNotice title="This is what the customer sees">
                        The customer can accept the quote here. You cannot,
                        because you are signed in as staff.
                    </CustomerNotice>
                )}

                <CustomerContact contact={contact} />
            </div>
        </>
    );
}
