import type { BookingSlotValues, WindowChoices } from '@/types';

/** Whether the technician is free in this window, by its place in the day. */
export function isFreeWindow(
    { free }: WindowChoices,
    technicianId: number | null,
    date: string,
    index: number,
): boolean {
    return free.some(
        (window) =>
            window.technicianId === technicianId &&
            window.date === date &&
            window.index === index,
    );
}

/** Whether the chosen time is among the free ones on screen. */
export function isSlotOnScreen(
    choices: WindowChoices,
    { technician_id: technicianId, date, window }: BookingSlotValues,
): boolean {
    const windows = choices.days.find((day) => day.date === date)?.windows;
    const index = windows?.findIndex(({ start }) => start === window) ?? -1;

    return index >= 0 && isFreeWindow(choices, technicianId, date, index);
}
