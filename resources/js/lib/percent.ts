const percent = new Intl.NumberFormat(undefined, {
    style: 'percent',
    maximumFractionDigits: 1,
});

/** A share from 0 to 1 as "33.3%". */
export function formatPercent(share: number): string {
    return percent.format(share);
}
