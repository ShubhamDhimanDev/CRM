import type { ReactNode } from 'react';
import { ListCell } from '@/components/data-table/list-cell';
import { groupCustomFields } from '@/lib/custom-fields';
import type {
    CustomFieldFormValue,
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from '@/types';

/** The address when it is safe to link to, so never `javascript:`. */
function webAddress(value: string): string | null {
    try {
        const { protocol, href } = new URL(value);

        return protocol === 'https:' || protocol === 'http:' ? href : null;
    } catch {
        return null;
    }
}

function linkFor(
    display: CustomFieldLayoutItem['display'],
    value: string,
): string | null {
    switch (display) {
        case 'link':
            return webAddress(value);
        case 'email':
            return `mailto:${value}`;
        case 'phone':
            return `tel:${value.replaceAll(/[^\d+]/g, '')}`;
        default:
            return null;
    }
}

/** The value of a custom field, by the display its type asks for. */
export function CustomFieldValue({
    field,
    value,
}: {
    field: CustomFieldLayoutItem;
    value: CustomFieldFormValue | undefined;
}): ReactNode {
    if (field.display === 'badge' || field.display === 'badges') {
        const chosen = Array.isArray(value) ? value : value ? [value] : [];

        return (
            <ListCell
                type="multi"
                value={chosen.map((item) => {
                    const option = field.options.find(
                        (candidate) => candidate.value === item,
                    );

                    return {
                        label: option?.label ?? String(item),
                        colour: option?.colour,
                    };
                })}
            />
        );
    }

    if (Array.isArray(value)) {
        return value.join(', ');
    }

    const href =
        typeof value === 'string' && value !== ''
            ? linkFor(field.display, value)
            : null;

    if (href) {
        return (
            <a
                href={href}
                className="break-all underline underline-offset-4"
                {...(field.display === 'link'
                    ? { target: '_blank', rel: 'noopener noreferrer' }
                    : {})}
            >
                {value}
            </a>
        );
    }

    return (
        <ListCell
            type={
                field.display === 'number' || field.display === 'date'
                    ? field.display
                    : 'text'
            }
            value={value}
        />
    );
}

/** The custom fields of a record page, after its standard fields. */
export function CustomFieldValues({
    fields,
    values,
}: {
    /** From `CustomFields::layoutFor()`. */
    fields: CustomFieldLayoutItem[];
    /** From `CustomFields::valuesFor()`. */
    values: CustomFieldFormValues;
}) {
    return groupCustomFields(fields).map((group) => (
        <section
            key={group.label ?? ''}
            className="@container space-y-4 panel p-5 md:p-6"
        >
            {group.label && (
                <h3 className="text-xl font-medium">{group.label}</h3>
            )}
            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                {group.fields.map((field) => (
                    <div key={field.key} className="min-w-0 text-sm">
                        <dt className="text-muted-foreground">{field.label}</dt>
                        <dd className="break-words">
                            <CustomFieldValue
                                field={field}
                                value={values[field.key]}
                            />
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    ));
}
