type NumberDate = { year: string; month: string };

/**
 * How a document number looks, for the example on the numbering page. The
 * server writes the real ones (`SequencePattern::render()`), and checks the
 * pattern. Null while the pattern has no place for the number.
 */
export function documentNumber(
    pattern: string,
    number: string,
    { year, month }: NumberDate,
): string | null {
    if (pattern.match(/\{SEQ(:[1-9]\d?)?\}/g)?.length !== 1) {
        return null;
    }

    return pattern
        .trim()
        .replace(
            /\{(YYYY|YY|MM|SEQ(?::([1-9]\d?))?)\}/g,
            (_, token, digits) => {
                switch (token) {
                    case 'YYYY':
                        return year;
                    case 'YY':
                        return year.slice(-2);
                    case 'MM':
                        return month;
                    default:
                        return number.padStart(Number(digits ?? 0), '0');
                }
            },
        );
}
