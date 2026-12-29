const times = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });

/** How many times something was won back, as "4.2x"; null without a number. */
export function formatTimes(value: number | null | undefined): string | null {
    return value === null || value === undefined
        ? null
        : `${times.format(value)}x`;
}
