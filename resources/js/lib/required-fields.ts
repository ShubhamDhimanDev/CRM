import type { CustomFieldFormValues, CustomFieldLayoutItem } from '@/types';

/**
 * Helpers for the deal fields a stage requires. The server names the ones
 * that are missing in its errors, as `value` and `custom_fields.<key>`.
 */

/** The deal fields the errors are about. */
export function missingFields(errors: object): string[] {
    const fields = Object.keys(errors)
        .filter((key) => key === 'value' || key.startsWith('custom_fields.'))
        // A list field's errors go one level deeper.
        .map((key) => key.split('.').slice(0, 2).join('.'));

    return [...new Set(fields)];
}

/** The custom fields among the missing ones, to ask for as required. */
export function requiredCustomFields(
    layout: CustomFieldLayoutItem[],
    fields: string[],
): CustomFieldLayoutItem[] {
    return layout
        .filter(({ key }) => fields.includes(`custom_fields.${key}`))
        .map((field) => ({ ...field, isRequired: true }));
}

/**
 * What the asked fields start with: an unticked box means "no", which is an
 * answer; the others start empty.
 */
export function startingValues(
    layout: CustomFieldLayoutItem[],
    fields: string[],
): CustomFieldFormValues {
    return Object.fromEntries(
        requiredCustomFields(layout, fields)
            .filter(({ input }) => input === 'checkbox')
            .map(({ key }) => [key, false]),
    );
}

/** The first error that belongs to none of the shown fields. */
export function errorOutside(
    errors: object,
    shown: string[],
): string | undefined {
    return Object.entries(errors as Record<string, string>).find(
        ([key]) =>
            !shown.some(
                (field) => key === field || key.startsWith(`${field}.`),
            ),
    )?.[1];
}
