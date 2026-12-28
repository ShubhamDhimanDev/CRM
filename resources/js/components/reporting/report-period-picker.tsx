import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ListOption, ReportPeriodState } from '@/types';

const CUSTOM = 'custom';

type Props = {
    period: ReportPeriodState;
    options: ListOption[];
    errors: Partial<Record<string, string>>;
    /** The part of the address that names the period. */
    onChange: (query: Record<string, string>) => void;
};

/** Chooses the period of a report; own dates are sent with a button. */
export function ReportPeriodPicker({
    period,
    options,
    errors,
    onChange,
}: Props) {
    const [choice, setChoice] = useState(period.choice);
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);
    const error = errors.from ?? errors.to;

    function choose(value: string) {
        setChoice(value);

        if (value !== CUSTOM) {
            onChange({ period: value });
        }
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        onChange({ period: CUSTOM, from, to });
    }

    return (
        <form onSubmit={submit} className="space-y-2">
            <div className="flex flex-wrap items-end gap-3">
                <div className="grid gap-2">
                    <Label htmlFor="period">Period</Label>
                    <Select value={choice} onValueChange={choose}>
                        <SelectTrigger id="period" className="w-44">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {options.map(({ value, label }) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                {choice === CUSTOM && (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="from">First day</Label>
                            <Input
                                id="from"
                                type="date"
                                value={from}
                                onChange={(event) =>
                                    setFrom(event.target.value)
                                }
                                aria-invalid={error ? true : undefined}
                                aria-describedby="period-error"
                                required
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="to">Last day</Label>
                            <Input
                                id="to"
                                type="date"
                                min={from}
                                value={to}
                                onChange={(event) => setTo(event.target.value)}
                                aria-invalid={error ? true : undefined}
                                aria-describedby="period-error"
                                required
                            />
                        </div>
                        <Button type="submit" variant="outline">
                            Show
                        </Button>
                    </>
                )}
            </div>
            <InputError id="period-error" message={error} />
        </form>
    );
}
