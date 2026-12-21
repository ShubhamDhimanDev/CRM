import type { CustomFieldLayoutItem } from '@/types';

export type CustomFieldGroup = {
    /** Null for the fields without a heading. */
    label: string | null;
    fields: CustomFieldLayoutItem[];
};

/**
 * The fields under their headings (DES-0005 "Layout"): a group stands where
 * its first field does, and fields keep their order inside it.
 */
export function groupCustomFields(
    fields: CustomFieldLayoutItem[],
): CustomFieldGroup[] {
    const groups = new Map<string | null, CustomFieldLayoutItem[]>();

    for (const field of fields) {
        groups.set(field.group, [...(groups.get(field.group) ?? []), field]);
    }

    return [...groups].map(([label, grouped]) => ({ label, fields: grouped }));
}
