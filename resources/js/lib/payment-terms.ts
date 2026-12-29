/** When an invoice is due, such as "14 days after the invoice date". */
export function dueText(days: number): string {
    if (days === 0) {
        return 'On receipt';
    }

    return days === 1
        ? '1 day after the invoice date'
        : `${days} days after the invoice date`;
}
