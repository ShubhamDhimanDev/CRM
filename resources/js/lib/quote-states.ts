import type { QuoteState } from '@/types';

/** The same words as `QuoteState::label()` on the server. */
export const quoteStateLabels: Record<QuoteState, string> = {
    draft: 'Draft',
    sent: 'Sent',
    expired: 'Expired',
    accepted: 'Accepted',
    superseded: 'Replaced',
    cancelled: 'Cancelled',
};

export function isQuoteState(value: unknown): value is QuoteState {
    return typeof value === 'string' && Object.hasOwn(quoteStateLabels, value);
}
