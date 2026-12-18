/**
 * Helpers for server validation errors keyed by field path, such as
 * `rates.1.percent` (Laravel's dotted keys for nested inputs).
 */

/** The error for a field path, if the server returned one. */
export function fieldError(errors: object, path: string): string | undefined {
    return (errors as Record<string, string | undefined>)[path];
}

/** The first error for a path or any path below it (for list fields). */
export function errorWithin(errors: object, path: string): string | undefined {
    const entries = Object.entries(
        errors as Record<string, string | undefined>,
    );

    return (
        entries.find(([key]) => key === path)?.[1] ??
        entries.find(([key]) => key.startsWith(`${path}.`))?.[1]
    );
}

/** The ids of a field's help text and error, for `aria-describedby`. */
export function describedBy(id: string): string {
    return `${id}-description ${id}-error`;
}

/**
 * The `id`, `aria-describedby` and `aria-invalid` of a form control, so a
 * screen reader announces its help text and server error on focus.
 */
export function controlProps(id: string, error?: string) {
    return {
        id,
        'aria-describedby': describedBy(id),
        'aria-invalid': error ? true : undefined,
    };
}
