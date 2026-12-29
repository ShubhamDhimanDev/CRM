import type {
    ContactDetails,
    ContactMergeSide,
    CustomFieldFormValue,
    CustomFieldLayoutItem,
    PostalAddress,
} from '@/types';

export function addressLines(contact: PostalAddress): string[] {
    const place = [contact.locality, contact.region, contact.postcode]
        .filter(Boolean)
        .join(' ');

    return [
        contact.addressLine1,
        contact.addressLine2,
        place,
        contact.countryCode,
    ].filter((line): line is string => Boolean(line));
}

/** A field to compare, with the value of each contact in page order. */
export type MergeField = {
    /** Its key in the request: `fields.<name>` or `custom_fields.<name>`. */
    group: 'fields' | 'custom_fields';
    name: string;
    label: string;
    sides: [MergeValue, MergeValue];
    isSame: boolean;
};

export type MergeValue = {
    isEmpty: boolean;
    lines: string[];
    /** Set for a custom field, which has its own display. */
    custom?: { field: CustomFieldLayoutItem; value: CustomFieldFormValue };
};

function text(lines: (string | null | undefined)[]): MergeValue {
    const filled = lines.filter((line): line is string => Boolean(line));

    return { isEmpty: filled.length === 0, lines: filled };
}

function ownerOf({ owner, team }: ContactDetails): MergeValue {
    return text([
        owner?.name,
        team && (owner ? `Team: ${team.name}` : `No owner, team: ${team.name}`),
    ]);
}

function addressOf(contact: ContactDetails): MergeValue {
    const address = addressLines(contact);

    // A country alone is no address, as on the server.
    return {
        isEmpty: address.length === (contact.countryCode ? 1 : 0),
        lines: address,
    };
}

function isEmptyValue(value: CustomFieldFormValue): boolean {
    return (
        value === null ||
        value === '' ||
        (Array.isArray(value) && value.length === 0)
    );
}

function comparable(value: CustomFieldFormValue): string {
    return JSON.stringify(Array.isArray(value) ? [...value].sort() : value);
}

/** The fields at least one of the contacts has a value for. */
export function mergeFields([first, second]: [
    ContactMergeSide,
    ContactMergeSide,
]): MergeField[] {
    const standard: [
        string,
        string,
        (contact: ContactDetails) => MergeValue,
    ][] = [
        [
            'name',
            'Name',
            (contact) =>
                text([
                    [contact.firstName, contact.lastName]
                        .filter(Boolean)
                        .join(' '),
                ]),
        ],
        ['email', 'Email', (contact) => text([contact.email])],
        ['phone', 'Phone', (contact) => text([contact.phone])],
        ['address', 'Address', addressOf],
        ['company', 'Company', ({ company }) => text([company?.name])],
        ['owner', 'Owner', ownerOf],
    ];

    const fields: MergeField[] = standard.map(([name, label, valueOf]) => {
        const sides: [MergeValue, MergeValue] = [
            valueOf(first),
            valueOf(second),
        ];

        return {
            group: 'fields',
            name,
            label,
            sides,
            isSame:
                JSON.stringify(sides[0].lines) ===
                JSON.stringify(sides[1].lines),
        };
    });

    first.customFieldLayout.forEach((field, index) => {
        const values = [first, second].map(
            ({ customFields }) => customFields[field.key] ?? null,
        );
        // Each layout has the archived options of its own contact.
        const layouts = [field, second.customFieldLayout[index] ?? field];
        const [left, right] = values.map((value, side) => ({
            isEmpty: isEmptyValue(value),
            lines: [],
            custom: { field: layouts[side], value },
        }));

        fields.push({
            group: 'custom_fields',
            name: field.key,
            label: field.label,
            sides: [left, right],
            isSame:
                (left.isEmpty && right.isEmpty) ||
                comparable(values[0]) === comparable(values[1]),
        });
    });

    return fields.filter(
        ({ sides, isSame }) => !(isSame && sides.every((side) => side.isEmpty)),
    );
}

/** The side whose value is kept unless the user chooses: the kept contact's, if it has one. */
export function defaultSide(field: MergeField, keptSide: 0 | 1): 0 | 1 {
    const otherSide = keptSide === 0 ? 1 : 0;

    return field.sides[keptSide].isEmpty && !field.sides[otherSide].isEmpty
        ? otherSide
        : keptSide;
}
