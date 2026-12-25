import type {
    AssignmentChoices,
    AssignmentConditions,
    AssignmentOption,
    ListOption,
} from '@/types';

/** The conditions of an assignment rule, in the order they are shown. */
export const ASSIGNMENT_CONDITIONS = [
    { key: 'sources', label: 'Source', choices: 'sources' },
    { key: 'channels', label: 'Channel', choices: 'channels' },
    { key: 'service_areas', label: 'Service area', choices: 'serviceAreas' },
    { key: 'pipelines', label: 'Pipeline', choices: 'pipelines' },
] as const satisfies {
    key: keyof AssignmentConditions;
    label: string;
    choices: keyof AssignmentChoices;
}[];

/**
 * What can be chosen now, plus what is already used although it is archived,
 * deactivated or removed, marked with `goneLabel`.
 */
export function optionsWith(
    options: AssignmentOption[],
    used: string[],
    goneLabel = 'archived',
): ListOption[] {
    const removed = used.filter(
        (value) => !options.some((option) => option.value === value),
    );

    return [
        ...options
            .filter(({ value, isGone }) => !isGone || used.includes(value))
            .map(({ value, label, isGone }) => ({
                value,
                label: isGone ? `${label} (${goneLabel})` : label,
            })),
        ...removed.map((value) => ({ value, label: `${value} (removed)` })),
    ];
}

/** The names of the used options, in the order they are used. */
export function optionNames(
    options: AssignmentOption[],
    used: string[],
    goneLabel?: string,
): string[] {
    const known = optionsWith(options, used, goneLabel);

    return used.map(
        (value) => known.find((option) => option.value === value)?.label ?? '',
    );
}

/** Which leads a rule is for, one text per condition that is set. */
export function describeAssignmentConditions(
    conditions: AssignmentConditions,
    choices: AssignmentChoices,
): string[] {
    const texts = ASSIGNMENT_CONDITIONS.filter(
        ({ key }) => conditions[key].length > 0,
    ).map(
        (condition) =>
            `${condition.label}: ${optionNames(choices[condition.choices], conditions[condition.key]).join(' or ')}`,
    );

    return texts.length > 0 ? texts : ['Every lead'];
}
