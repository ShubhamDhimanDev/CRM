/**
 * Custom fields and tags (DES-0005, TASK-0030): the admin page that defines
 * the fields, and the definitions other modules' forms and record pages use.
 */

export type CustomFieldInputKind =
    | 'text'
    | 'number'
    | 'date'
    | 'select'
    | 'multi-select'
    | 'checkbox';

export type CustomFieldDisplayKind =
    | 'text'
    | 'number'
    | 'date'
    | 'badge'
    | 'badges'
    | 'yes-no'
    | 'link'
    | 'email'
    | 'phone';

export type CustomFieldOption = {
    /** Permanent; the label may change. */
    value: string;
    label: string;
    /** `#RRGGBB`. */
    colour: string | null;
    archived: boolean;
};

/** A field on a form or record page (`CustomFields::layoutFor()`). */
export type CustomFieldLayoutItem = {
    key: string;
    label: string;
    input: CustomFieldInputKind;
    display: CustomFieldDisplayKind;
    isRequired: boolean;
    helpText: string | null;
    /** The heading it goes under. */
    group: string | null;
    /** Active options, and archived ones the record still has. */
    options: CustomFieldOption[];
    limits: {
        maxLength: number | null;
        /** A number, or a `YYYY-MM-DD` date, as is `max`. */
        min: string | null;
        max: string | null;
        decimals: number | null;
        maxSelections: number | null;
    };
};

/** Numbers are strings, so nothing is lost to rounding; null is "empty". */
export type CustomFieldFormValue = string | boolean | string[] | null;

/** Values keyed by field key, as `CustomFields::valuesFor()` returns them. */
export type CustomFieldFormValues = Record<string, CustomFieldFormValue>;

/** A field on the admin page. */
export type CustomFieldSummary = {
    id: number;
    key: string;
    label: string;
    /** A key of `CustomFieldTypeSummary`. */
    type: string;
    config: Record<string, string | number | boolean | null>;
    options: CustomFieldOption[];
    isRequired: boolean;
    helpText: string | null;
    group: string | null;
    showOnDocuments: boolean;
    isArchived: boolean;
};

export type CustomFieldTypeSummary = {
    key: string;
    label: string;
    input: CustomFieldInputKind;
    usesOptions: boolean;
    /** The names of its settings, such as `max_length`. */
    settings: string[];
};

/** A record type that takes custom fields, such as deals. */
export type CustomFieldRecordType = {
    alias: string;
    label: string;
    pluralLabel: string;
    /** Its fields may print on quotes and invoices. */
    onDocuments: boolean;
};

export type CustomFieldsPageProps = {
    recordTypes: CustomFieldRecordType[];
    /** Null while no module offers a record type with custom fields. */
    activeType: string | null;
    /** In layout order. */
    fields: CustomFieldSummary[];
    fieldTypes: CustomFieldTypeSummary[];
};

export type TagSuggestion = {
    id: number;
    name: string;
    colour: string | null;
};
