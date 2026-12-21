import { useState } from 'react';
import { FilterValueInput } from '@/components/filters/filter-value-input';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    filterTexts,
    filterValueKind,
    isCompleteFilter,
    operatorLabel,
    toFilterValue,
} from '@/lib/list-filters';
import type { ActiveListFilter, ListFilterDefinition } from '@/types';

type Props = {
    filters: ListFilterDefinition[];
    /** The filter to change; leave out to add one. */
    active?: ActiveListFilter;
    onApply: (filter: ActiveListFilter) => void;
};

/**
 * Builds one filter: what, how and the value. Mount it only while it is
 * open, so it starts from the current filter every time.
 */
export function FilterEditor({ filters, active, onApply }: Props) {
    const [filterKey, setFilterKey] = useState(active?.filter ?? '');
    const [operator, setOperator] = useState(active?.operator);
    const [texts, setTexts] = useState(filterTexts(active?.value));

    const definition = filters.find(({ key }) => key === filterKey);
    const kind =
        definition && operator && filterValueKind(definition, operator);

    function chooseFilter(key: string) {
        setFilterKey(key);
        setOperator(filters.find((filter) => filter.key === key)?.operators[0]);
        setTexts([]);
    }

    function chooseOperator(value: string) {
        const next = definition?.operators.find((item) => item === value);

        if (!definition || !next) {
            return;
        }

        // "Is before" and "is after" take the same value, a range does not.
        if (filterValueKind(definition, next) !== kind) {
            setTexts([]);
        }

        setOperator(next);
    }

    return (
        <form
            className="grid gap-3"
            onSubmit={(event) => {
                event.preventDefault();

                if (operator && kind && isCompleteFilter(kind, texts)) {
                    onApply({
                        filter: filterKey,
                        operator,
                        value: toFilterValue(kind, texts),
                    });
                }
            }}
        >
            {active ? (
                <p className="text-sm font-medium">{definition?.label}</p>
            ) : (
                <Select value={filterKey} onValueChange={chooseFilter}>
                    <SelectTrigger
                        className="w-full"
                        aria-label="What to filter by"
                    >
                        <SelectValue placeholder="Filter by" />
                    </SelectTrigger>
                    <SelectContent>
                        {filters.map((filter) => (
                            <SelectItem key={filter.key} value={filter.key}>
                                {filter.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}

            {definition && operator && kind && (
                <>
                    <Select value={operator} onValueChange={chooseOperator}>
                        <SelectTrigger
                            className="w-full"
                            aria-label={`How to compare ${definition.label}`}
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {definition.operators.map((item) => (
                                <SelectItem key={item} value={item}>
                                    {operatorLabel(item)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <FilterValueInput
                        definition={definition}
                        kind={kind}
                        value={texts}
                        onChange={setTexts}
                    />
                    <Button
                        type="submit"
                        size="sm"
                        disabled={!isCompleteFilter(kind, texts)}
                    >
                        Apply
                    </Button>
                </>
            )}
        </form>
    );
}
