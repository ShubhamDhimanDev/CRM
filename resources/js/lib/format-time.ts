/** A `HH:MM` time in the user's own notation. */
export function formatTime(time: string): string {
    return new Intl.DateTimeFormat(undefined, {
        timeStyle: 'short',
        timeZone: 'UTC',
    }).format(new Date(`2000-01-01T${time}:00Z`));
}
