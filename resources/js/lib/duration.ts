const MINUTES_PER_HOUR = 60;
const MINUTES_PER_DAY = 24 * MINUTES_PER_HOUR;

function part(value: number, unit: 'day' | 'hour' | 'minute'): string {
    return new Intl.NumberFormat(undefined, {
        style: 'unit',
        unit,
        unitDisplay: 'short',
    }).format(value);
}

/** A length of time to the minute, or to the hour from a day on: "2 hr 5 min". */
export function shortDuration(seconds: number): string {
    const minutes = Math.max(1, Math.round(seconds / 60));

    if (minutes < MINUTES_PER_HOUR) {
        return part(minutes, 'minute');
    }

    if (minutes < MINUTES_PER_DAY) {
        const rest = minutes % MINUTES_PER_HOUR;
        const hours = part(Math.floor(minutes / MINUTES_PER_HOUR), 'hour');

        return rest === 0 ? hours : `${hours} ${part(rest, 'minute')}`;
    }

    const rest = Math.floor((minutes % MINUTES_PER_DAY) / MINUTES_PER_HOUR);
    const days = part(Math.floor(minutes / MINUTES_PER_DAY), 'day');

    return rest === 0 ? days : `${days} ${part(rest, 'hour')}`;
}
