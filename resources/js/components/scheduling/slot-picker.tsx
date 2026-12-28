import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { RouteDefinition } from '@/wayfinder';
import { SelectField } from '@/components/admin/select-field';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { isFreeWindow } from '@/lib/booking-slots';
import { fieldError } from '@/lib/form-errors';
import type { BookingDay, BookingSlotValues, WindowChoices } from '@/types';

type Props = {
    choices: WindowChoices;
    value: BookingSlotValues;
    onChange: (value: BookingSlotValues) => void;
    errors: object;
    /** The same page starting at another day. */
    pageFrom: (day: string) => RouteDefinition<'get'>;
};

/** Chooses a technician, one of their free times, and how long it takes. */
export function SlotPicker({
    choices,
    value,
    onChange,
    errors,
    pageFrom,
}: Props) {
    const { days, technicians, maxWindows } = choices;
    const technician = technicians.find(({ id }) => id === value.technician_id);
    const isFree = (date: string, index: number) =>
        isFreeWindow(choices, value.technician_id, date, index);
    const chosenDay = days.find(({ date }) => date === value.date);
    const lengths = chosenDay
        ? possibleEnds(chosenDay, value.window, maxWindows, isFree)
        : [];
    const hasFreeTime = days.some(({ date, windows }) =>
        windows.some((_, index) => isFree(date, index)),
    );
    const timeError =
        fieldError(errors, 'window') ??
        fieldError(errors, 'date') ??
        fieldError(errors, 'deal') ??
        fieldError(errors, 'booking');

    if (technicians.length === 0) {
        return (
            <EmptyState
                title="Nobody can be booked yet"
                description="Somebody who manages technicians has to add them first."
            />
        );
    }

    return (
        <div className="space-y-6">
            <SelectField
                id="technician_id"
                label="Technician"
                placeholder="Choose a technician"
                options={technicians.map(({ id, name }) => ({
                    value: String(id),
                    label: name,
                }))}
                value={technician ? String(technician.id) : null}
                onChange={(id) =>
                    onChange({
                        technician_id: Number(id),
                        date: '',
                        window: '',
                        windows: 1,
                    })
                }
                error={fieldError(errors, 'technician_id')}
            />

            {technician && (
                <fieldset
                    className="space-y-3"
                    aria-describedby={timeError ? 'window-error' : undefined}
                >
                    <legend className="text-sm font-medium">
                        Free times of {technician.name}
                    </legend>
                    <div className="flex flex-wrap items-center gap-2">
                        {choices.previous && (
                            <WeekLink
                                to={pageFrom(choices.previous)}
                                label="Earlier days"
                            >
                                <ChevronLeft aria-hidden="true" />
                                Earlier
                            </WeekLink>
                        )}
                        <WeekLink
                            to={pageFrom(choices.next)}
                            label="Later days"
                        >
                            Later
                            <ChevronRight aria-hidden="true" />
                        </WeekLink>
                        <p className="text-sm text-muted-foreground">
                            {days[0].label} - {days[days.length - 1].label}
                        </p>
                    </div>

                    {!hasFreeTime && (
                        <p
                            className="text-sm text-muted-foreground"
                            role="status"
                        >
                            {technician.name} has no free time in these days.
                        </p>
                    )}

                    <div className="space-y-3">
                        {days.map((day) => {
                            const windows = day.windows.flatMap(
                                (window, index) =>
                                    isFree(day.date, index) ? [window] : [],
                            );

                            return (
                                windows.length > 0 && (
                                    <div
                                        key={day.date}
                                        className="grid gap-2 sm:grid-cols-[9rem_1fr]"
                                    >
                                        <p className="pt-1.5 text-sm font-medium">
                                            {day.label}
                                            {day.isToday && ' (today)'}
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            {windows.map((window) => (
                                                <label
                                                    key={window.start}
                                                    className="cursor-pointer rounded-full border border-input bg-card px-4 py-1.5 text-sm has-checked:border-primary has-checked:bg-primary has-checked:text-primary-foreground has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                                                >
                                                    <input
                                                        type="radio"
                                                        name="slot"
                                                        className="sr-only"
                                                        aria-invalid={
                                                            timeError
                                                                ? true
                                                                : undefined
                                                        }
                                                        checked={
                                                            value.date ===
                                                                day.date &&
                                                            value.window ===
                                                                window.start
                                                        }
                                                        onChange={() =>
                                                            onChange({
                                                                ...value,
                                                                date: day.date,
                                                                window: window.start,
                                                                windows: 1,
                                                            })
                                                        }
                                                    />
                                                    <span className="sr-only">
                                                        {day.label},{' '}
                                                    </span>
                                                    {window.startLabel} -{' '}
                                                    {window.endLabel}
                                                </label>
                                            ))}
                                        </div>
                                    </div>
                                )
                            );
                        })}
                    </div>
                    <InputError id="window-error" message={timeError} />
                </fieldset>
            )}

            {(lengths.length > 1 || fieldError(errors, 'windows')) && (
                <SelectField
                    id="windows"
                    label="Until"
                    description="A longer job can take several windows in a row."
                    options={lengths.map((end, index) => ({
                        value: String(index + 1),
                        label: end,
                    }))}
                    value={String(value.windows)}
                    onChange={(windows) =>
                        onChange({ ...value, windows: Number(windows) })
                    }
                    error={fieldError(errors, 'windows')}
                />
            )}
        </div>
    );
}

/** When a job from the window on could end: as long as the next one is free. */
function possibleEnds(
    day: BookingDay,
    start: string,
    maximum: number,
    isFree: (date: string, index: number) => boolean,
): string[] {
    const first = day.windows.findIndex((window) => window.start === start);
    const ends: string[] = [];

    for (
        let index = first;
        first >= 0 && index < first + maximum && isFree(day.date, index);
        index++
    ) {
        ends.push(day.windows[index].endLabel);
    }

    return ends;
}

function WeekLink({
    to,
    label,
    children,
}: {
    to: RouteDefinition<'get'>;
    label: string;
    children: React.ReactNode;
}) {
    return (
        <Button variant="outline" size="sm" asChild>
            <Link
                href={to}
                only={['choices']}
                preserveState
                preserveScroll
                replace
                aria-label={label}
            >
                {children}
            </Link>
        </Button>
    );
}
