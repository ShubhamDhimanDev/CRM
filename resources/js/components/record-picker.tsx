import { SearchCombobox } from '@/components/search-combobox';
import { Button } from '@/components/ui/button';
import { useQuickSearch } from '@/hooks/use-quick-search';
import { controlProps } from '@/lib/form-errors';
import type { SearchResult } from '@/types';

export type PickedRecord = Pick<SearchResult, 'id' | 'title' | 'detail'> & {
    /** Its record type, such as `contacts.contact`. */
    type: string;
};

type Props = {
    /** The id of the text box; label it with a `FormField`. */
    id: string;
    /** The record types to choose from. */
    types: string[];
    /** What is chosen, in lower case, such as "contact". */
    noun: string;
    placeholder: string;
    value: PickedRecord | null;
    onChange: (record: PickedRecord | null) => void;
    error?: string;
};

/** Finds one of the records the user can see with the quick search. */
export function RecordPicker({
    id,
    types,
    noun,
    placeholder,
    value,
    onChange,
    error,
}: Props) {
    const { text, groups, status, search } = useQuickSearch(
        types.length === 1 ? types[0] : undefined,
    );
    const options = groups
        .filter(({ key }) => types.includes(key))
        .flatMap(({ key: type, label, results }) =>
            results.map((record) => ({
                key: `${type}-${record.id}`,
                title: record.title,
                detail: [types.length > 1 && label, record.detail]
                    .filter(Boolean)
                    .join(', '),
                record: { ...record, type },
            })),
        );

    if (value) {
        return (
            <div className="flex items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
                <div className="min-w-0">
                    <p className="truncate font-medium">{value.title}</p>
                    {value.detail && (
                        <p className="truncate text-muted-foreground">
                            {value.detail}
                        </p>
                    )}
                </div>
                <Button
                    {...controlProps(id, error)}
                    // The text box it replaces had the focus.
                    autoFocus
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={`Choose another ${noun} than ${value.title}`}
                    onClick={() => onChange(null)}
                >
                    Change
                </Button>
            </div>
        );
    }

    return (
        <SearchCombobox
            id={id}
            noun={noun}
            placeholder={placeholder}
            text={text}
            options={options}
            status={status}
            error={error}
            onSearch={search}
            onPick={({ record }) => {
                onChange(record);
                search('');
            }}
        />
    );
}
