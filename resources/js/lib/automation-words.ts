import type { OffsetUnit, StepDetail, StepOffset } from '@/types';

export const UNIT_OPTIONS: { value: OffsetUnit; label: string }[] = [
    { value: 'minutes', label: 'Minutes' },
    { value: 'hours', label: 'Hours' },
    { value: 'days', label: 'Days' },
    { value: 'weeks', label: 'Weeks' },
];

/** What a waiting time counts from: "after the due date", "after it starts". */
export function offsetAnchor({ direction, anchor }: StepOffset): string {
    return `${direction} ${anchor ?? 'it starts'}`;
}

/** "3 business days after the due date, at 09:00"; "Straight away" for none. */
export function describeOffset(offset: StepOffset | null): string {
    if (offset === null) {
        return 'Straight away';
    }

    const { value, unit, at, businessDays } = offset;

    if (value === null) {
        return 'Its waiting time is not set';
    }

    const time = at === null ? '' : `, at ${at}`;

    if (value === 0) {
        return `${offset.anchor === null ? 'When it starts' : `On ${offset.anchor}`}${time}`;
    }

    const unitLabel = value === 1 ? unit.slice(0, -1) : unit;

    return `${value} ${businessDays ? 'business ' : ''}${unitLabel} ${offsetAnchor(offset)}${time}`;
}

/** "Message: Invoice overdue". */
export function describeDetails(details: StepDetail[]): string {
    return details.map(({ label, value }) => `${label}: ${value}`).join(' · ');
}
