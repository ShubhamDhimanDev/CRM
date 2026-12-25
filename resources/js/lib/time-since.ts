const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

function count(value: number, unit: 'day' | 'hour' | 'minute'): string {
    return new Intl.NumberFormat(undefined, {
        style: 'unit',
        unit,
        unitDisplay: 'long',
    }).format(value);
}

/** How long ago a moment was, in its largest whole unit: "3 days". */
export function timeSince(moment: string, now: number = Date.now()): string {
    const elapsed = Math.max(0, now - new Date(moment).getTime());

    if (elapsed >= DAY) {
        return count(Math.floor(elapsed / DAY), 'day');
    }

    if (elapsed >= HOUR) {
        return count(Math.floor(elapsed / HOUR), 'hour');
    }

    return count(Math.max(1, Math.floor(elapsed / MINUTE)), 'minute');
}
