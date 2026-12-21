import { useId } from 'react';
import { OptionChecklist } from '@/components/option-checklist';
import { TagFilterChecklist } from '@/components/tags/tag-filter-checklist';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { FilterValueKind } from '@/lib/list-filters';
import type { ListFilterDefinition } from '@/types';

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

/** The value of a filter, in the form its operator needs. */
export function FilterValueInput({ definition, kind, value, onChange }: Props) {
    const id = useId();
    const type = inputTypeOf(definition);
    const step = type === 'number' ? 'any' : undefined;

    switch (kind) {
        case 'none':
            return null;
        case 'options':
            if (definition.type === 'tag') {
                return (
                    <TagFilterChecklist
                        label={definition.label}
                        knownTags={definition.options ?? []}
                        value={value}
                        onChange={onChange}
                    />
                );
            }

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
