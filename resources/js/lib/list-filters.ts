import type {
    ActiveListFilter,
    FilterOperator,
    ListFilterDefinition,
    ListFilterValue,
} from '@/types';

/** How the value of a filter is entered; `CustomFieldQuery` documents the shapes. */
export type FilterValueKind =
    | 'none'
    | 'single'
    | 'range'
    | 'days'
    | 'option'
    | 'options';

const operatorLabels: Record<FilterOperator, string> = {
    equals: 'is',
    not_equals: 'is not',
    contains: 'contains',
    starts_with: 'starts with',
    lt: 'is less than',
    lte: 'is at most',
    gt: 'is more than',
    gte: 'is at least',
    between: 'is between',
    on: 'is on',
    before: 'is before',
    after: 'is after',
    today: 'is today',
    last_days: 'is in the last days',
    next_days: 'is in the next days',
    is_any_of: 'is any of',
    has_any_of: 'has any of',
    has_all_of: 'has all of',
    has_none_of: 'has none of',
    is_true: 'is yes',
    is_false: 'is no',
    empty: 'is empty',
    not_empty: 'is not empty',
};

export function operatorLabel(operator: FilterOperator): string {
    return operatorLabels[operator];
}

export function filterValueKind(
    definition: ListFilterDefinition,
    operator: FilterOperator,
): FilterValueKind {
    switch (operator) {
        case 'today':
        case 'is_true':
        case 'is_false':
        case 'empty':
        case 'not_empty':
            return 'none';
        case 'between':
            return 'range';
        case 'last_days':
        case 'next_days':
            return 'days';
        case 'is_any_of':
        case 'has_any_of':
        case 'has_all_of':
        case 'has_none_of':
            return 'options';
        default:
            return definition.options === null ? 'single' : 'option';
    }
}

/** The value as a list of texts, whichever shape it has. */
export function filterTexts(value: ListFilterValue | undefined): string[] {
    if (value === null || value === undefined) {
        return [];
    }

    return (Array.isArray(value) ? value : [value]).map(String);
}

/** Whether the texts are enough to filter with. */
export function isCompleteFilter(
    kind: FilterValueKind,
    texts: string[],
): boolean {
    const filled = texts.filter((text) => text.trim() !== '');

    switch (kind) {
        case 'none':
            return true;
        case 'range':
            return filled.length === 2;
        default:
            return filled.length > 0;
    }
}

/** The value in the shape the server takes. */
export function toFilterValue(
    kind: FilterValueKind,
    texts: string[],
): ListFilterValue {
    const trimmed = texts.map((text) => text.trim());

    switch (kind) {
        case 'none':
            return null;
        case 'range':
        case 'options':
            return trimmed;
        default:
            return trimmed[0];
    }
}

/** A `YYYY-MM-DD` day in words, without shifting it to another time zone. */
export function formatDay(day: string): string {
    const date = new Date(`${day}T00:00:00Z`);

    return Number.isNaN(date.getTime())
        ? day
        : new Intl.DateTimeFormat(undefined, {
              dateStyle: 'medium',
              timeZone: 'UTC',
          }).format(date);
}

/** A filter in words, such as "Stage is any of New, Quoted". */
export function describeFilter(
    definition: ListFilterDefinition | undefined,
    active: ActiveListFilter,
): string {
    if (!definition) {
        return `${active.filter} ${operatorLabel(active.operator)}`;
    }

    const kind = filterValueKind(definition, active.operator);
    const texts = filterTexts(active.value);

    if (kind === 'none') {
        return `${definition.label} ${operatorLabel(active.operator)}`;
    }

    if (kind === 'days') {
        const direction = active.operator === 'last_days' ? 'last' : 'next';

        return `${definition.label} is in the ${direction} ${texts[0]} ${texts[0] === '1' ? 'day' : 'days'}`;
    }

    const labels = texts.map((text) => {
        const option = definition.options?.find(({ value }) => value === text);

        return (
            option?.label ??
            (definition.type === 'date' ? formatDay(text) : text)
        );
    });

    return `${definition.label} ${operatorLabel(active.operator)} ${labels.join(kind === 'range' ? ' and ' : ', ')}`;
}
