import { useId, useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { FilterValueKind } from '@/lib/list-filters';
import type { ListFilterDefinition, ListOption } from '@/types';

/** From this many options on, a checklist can be searched. */
const SEARCHABLE_FROM = 9;

/** The widest window the server takes for "in the last days". */
const MAX_DAYS = 3660;

type Props = {
    definition: ListFilterDefinition;
    kind: FilterValueKind;
    value: string[];
    onChange: (value: string[]) => void;
};

function inputTypeOf({ type }: ListFilterDefinition) {
    return type === 'number' || type === 'date' ? type : 'text';
}

function OptionChecklist({
    options,
    label,
    value,
    onChange,
}: {
    options: ListOption[];
    label: string;
    value: string[];
    onChange: (value: string[]) => void;
}) {
    const [search, setSearch] = useState('');
    const found = options.filter((option) =>
        option.label.toLowerCase().includes(search.trim().toLowerCase()),
    );

    return (
        <fieldset className="grid gap-2">
            <legend className="sr-only">{label}</legend>
            {options.length >= SEARCHABLE_FROM && (
                <Input
                    type="search"
                    aria-label={`Find in ${label}`}
                    placeholder="Find"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
            )}
            {found.length > 0 ? (
                <ul className="max-h-48 space-y-1 overflow-y-auto p-1">
                    {found.map((option) => (
                        <li key={option.value}>
                            <label className="flex items-center gap-2 py-1 text-sm">
                                <Checkbox
                                    checked={value.includes(option.value)}
                                    onCheckedChange={(checked) =>
                                        onChange(
                                            checked === true
                                                ? [...value, option.value]
                                                : value.filter(
                                                      (chosen) =>
                                                          chosen !==
                                                          option.value,
                                                  ),
                                        )
                                    }
                                />
                                {option.label}
                            </label>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">
                    There is nothing to choose.
                </p>
            )}
        </fieldset>
    );
}

/** The value of a filter, in the form its operator needs. */
export function FilterValueInput({ definition, kind, value, onChange }: Props) {
    const id = useId();
    const type = inputTypeOf(definition);
    const step = type === 'number' ? 'any' : undefined;

    switch (kind) {
        case 'none':
            return null;
        case 'options':
            return (
                <OptionChecklist
                    options={definition.options ?? []}
                    label={definition.label}
                    value={value}
                    onChange={onChange}
                />
            );
        case 'option':
            return (
                <Select
                    value={value[0] ?? ''}
                    onValueChange={(chosen) => onChange([chosen])}
                >
                    <SelectTrigger
                        className="w-full"
                        aria-label={`Value of ${definition.label}`}
                    >
                        <SelectValue placeholder="Choose" />
                    </SelectTrigger>
                    <SelectContent>
                        {(definition.options ?? []).map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            );
        case 'range':
            return (
                <div className="grid grid-cols-[auto_1fr] items-center gap-2 text-sm">
                    <label htmlFor={`${id}-from`}>From</label>
                    <Input
                        id={`${id}-from`}
                        type={type}
                        step={step}
                        value={value[0] ?? ''}
                        onChange={(event) =>
                            onChange([event.target.value, value[1] ?? ''])
                        }
                        required
                    />
                    <label htmlFor={`${id}-to`}>To</label>
                    <Input
                        id={`${id}-to`}
                        type={type}
                        step={step}
                        min={value[0] || undefined}
                        value={value[1] ?? ''}
                        onChange={(event) =>
                            onChange([value[0] ?? '', event.target.value])
                        }
                        required
                    />
                </div>
            );
        case 'days':
            return (
                <Input
                    type="number"
                    min={1}
                    max={MAX_DAYS}
                    step={1}
                    aria-label="Number of days"
                    placeholder="Number of days"
                    value={value[0] ?? ''}
                    onChange={(event) => onChange([event.target.value])}
                    required
                />
            );
        case 'single':
            return (
                <Input
                    type={type}
                    step={step}
                    maxLength={255}
                    aria-label={`Value of ${definition.label}`}
                    value={value[0] ?? ''}
                    onChange={(event) => onChange([event.target.value])}
                    required
                />
            );
    }
}
