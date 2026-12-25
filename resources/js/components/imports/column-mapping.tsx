import { FormField } from '@/components/admin/form-field';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { ImportField, ImportSetup } from '@/types';

/** The select cannot hold an empty value, so "left out" has its own. */
const LEFT_OUT = '__left_out__';

const EXAMPLES = 3;

type Props = {
    preview: ImportSetup['preview'];
    fields: ImportField[];
    mapping: (string | null)[];
    errors: object;
    onChange: (mapping: (string | null)[]) => void;
};

function examplesOf(rows: string[][], column: number): string {
    const values = rows.map((cells) => cells[column]).filter(Boolean);

    return [...new Set(values)].slice(0, EXAMPLES).join(' · ');
}

/** Where each column of the file goes. */
export function ColumnMapping({
    preview,
    fields,
    mapping,
    errors,
    onChange,
}: Props) {
    const groups = [...new Set(fields.map(({ group }) => group))];

    return (
        <ol className="divide-y rounded-lg border">
            {preview.columns.map((column, position) => {
                const id = `import-column-${position}`;
                const error = fieldError(errors, `mapping.${position}`);
                const examples = examplesOf(preview.rows, position);

                return (
                    <li
                        key={position}
                        className="p-3 sm:px-4 [&>div]:sm:grid-cols-[minmax(0,1fr)_18rem] [&>div]:sm:items-center"
                    >
                        <FormField
                            id={id}
                            label={column}
                            error={error}
                            className="[&_label]:min-w-0 [&_label]:break-words"
                            description={
                                examples === '' ? (
                                    'Empty in the first rows'
                                ) : (
                                    <span className="line-clamp-2 break-words">
                                        {examples}
                                    </span>
                                )
                            }
                        >
                            <Select
                                value={mapping[position] ?? LEFT_OUT}
                                onValueChange={(chosen) =>
                                    onChange(
                                        mapping.map((key, index) =>
                                            index === position
                                                ? chosen === LEFT_OUT
                                                    ? null
                                                    : chosen
                                                : key,
                                        ),
                                    )
                                }
                            >
                                <SelectTrigger
                                    {...controlProps(id, error)}
                                    className="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={LEFT_OUT}>
                                        Leave out
                                    </SelectItem>
                                    {groups.map((group) => (
                                        <SelectGroup key={group}>
                                            <SelectLabel>{group}</SelectLabel>
                                            {fields
                                                .filter(
                                                    (field) =>
                                                        field.group === group,
                                                )
                                                .map((field) => (
                                                    <SelectItem
                                                        key={field.key}
                                                        value={field.key}
                                                        disabled={
                                                            !field.takesSeveral &&
                                                            mapping[
                                                                position
                                                            ] !== field.key &&
                                                            mapping.includes(
                                                                field.key,
                                                            )
                                                        }
                                                    >
                                                        {field.label}
                                                    </SelectItem>
                                                ))}
                                        </SelectGroup>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                    </li>
                );
            })}
        </ol>
    );
}
