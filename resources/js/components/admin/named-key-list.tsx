import { Plus, X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { MoveButtons } from '@/components/admin/move-buttons';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { errorWithin, fieldError } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';

type Row = { id: string; key: string | null; label: string };

type Props<TRow extends Row> = {
    /** The name of the list in the form, such as `channels`. */
    field: string;
    /** What one entry is, such as "channel". */
    noun: string;
    rows: TRow[];
    errors: object;
    max: number;
    labelMax: number;
    onChange: (rows: TRow[]) => void;
    /** A new entry, given an id of its own. */
    newRow: (id: string) => TRow;
    /** The rest of an entry, next to its name. */
    children: (row: TRow, change: (values: Partial<TRow>) => void) => ReactNode;
    /** False for an entry that has to stay. */
    canRemove?: (row: TRow) => boolean;
};

/** A list of names in a settings form: add, rename, order and remove. */
export function NamedKeyList<TRow extends Row>({
    field,
    noun,
    rows,
    errors,
    max,
    labelMax,
    onChange,
    newRow,
    children,
    canRemove = () => true,
}: Props<TRow>) {
    const added = useRef<string | null>(null);
    const addButton = useRef<HTMLButtonElement>(null);
    const inputId = (row: Row) => `${field}-${row.id}`;

    useEffect(() => {
        if (added.current !== null) {
            document.getElementById(added.current)?.focus();
            added.current = null;
        }
    }, [rows]);

    function change(id: string, values: Partial<TRow>) {
        onChange(
            rows.map((row) => (row.id === id ? { ...row, ...values } : row)),
        );
    }

    function add() {
        const row = newRow(`new-${crypto.randomUUID()}`);
        added.current = inputId(row);
        onChange([...rows, row]);
    }

    return (
        <div className="space-y-3">
            <ul className="divide-y rounded-lg border">
                {rows.map((row, index) => {
                    const id = inputId(row);
                    const path = `${field}.${index}`;
                    const error = errorWithin(errors, path);
                    const name = row.label || `${noun} ${index + 1}`;

                    return (
                        <li key={row.id} className="space-y-2 p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <Input
                                    id={id}
                                    aria-label={`Name of ${noun} ${index + 1}`}
                                    aria-describedby={`${id}-error`}
                                    aria-invalid={
                                        fieldError(errors, `${path}.label`)
                                            ? true
                                            : undefined
                                    }
                                    value={row.label}
                                    maxLength={labelMax}
                                    onChange={(event) =>
                                        change(row.id, {
                                            label: event.target.value,
                                        } as Partial<TRow>)
                                    }
                                    className="min-w-0 flex-1 basis-48"
                                    required
                                />
                                {children(row, (values) =>
                                    change(row.id, values),
                                )}
                                <MoveButtons
                                    label={name}
                                    position={index}
                                    count={rows.length}
                                    onMove={(position) =>
                                        onChange(
                                            moveItem(rows, index, position),
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-8"
                                    aria-label={`Remove ${name}`}
                                    disabled={
                                        rows.length === 1 || !canRemove(row)
                                    }
                                    onClick={() => {
                                        onChange(
                                            rows.filter(
                                                (other) => other.id !== row.id,
                                            ),
                                        );
                                        addButton.current?.focus();
                                    }}
                                >
                                    <X aria-hidden="true" />
                                </Button>
                            </div>
                            <InputError id={`${id}-error`} message={error} />
                        </li>
                    );
                })}
            </ul>
            <InputError message={fieldError(errors, field)} />
            <Button
                ref={addButton}
                type="button"
                variant="outline"
                size="sm"
                disabled={rows.length >= max}
                onClick={add}
            >
                <Plus aria-hidden="true" />
                Add {noun}
            </Button>
        </div>
    );
}
