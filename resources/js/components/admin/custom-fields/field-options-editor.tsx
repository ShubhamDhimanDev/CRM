import { Plus, Trash2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { MoveButtons } from '@/components/admin/move-buttons';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { errorWithin, fieldError } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';
import type { CustomFieldOption } from '@/types';

/** What the colour picker starts with; an option without a colour has none. */
const FIRST_COLOUR = '#2563eb';

const MAX_OPTIONS = 200;

/** An option in the form; a new one has no `value` until it is saved. */
export type OptionDraft = Omit<CustomFieldOption, 'value'> & {
    /** Tells the rows apart while they move. */
    id: string;
    value: string | null;
};

type Props = {
    options: OptionDraft[];
    errors: object;
    onChange: (options: OptionDraft[]) => void;
};

/**
 * The options of a select field. Saved options are archived, not removed,
 * because records may still have them.
 */
export function FieldOptionsEditor({ options, errors, onChange }: Props) {
    const [addedId, setAddedId] = useState<string | null>(null);
    const addButton = useRef<HTMLButtonElement>(null);
    const listError = fieldError(errors, 'options');

    function change(id: string, changes: Partial<OptionDraft>) {
        onChange(
            options.map((option) =>
                option.id === id ? { ...option, ...changes } : option,
            ),
        );
    }

    function add() {
        const id = `new-${Date.now()}`;

        setAddedId(id);
        onChange([
            ...options,
            { id, value: null, label: '', colour: null, archived: false },
        ]);
    }

    return (
        <fieldset className="grid min-w-0 gap-2">
            <legend className="mb-2 text-sm font-medium">Options</legend>

            {options.length > 0 && (
                <ul className="grid gap-2">
                    {options.map((option, position) => {
                        const name = option.label || `option ${position + 1}`;
                        const errorId = `option-${option.id}-error`;
                        const error = errorWithin(
                            errors,
                            `options.${position}`,
                        );

                        return (
                            <li key={option.id} className="grid gap-1">
                                <div className="flex flex-wrap items-center gap-1">
                                    <MoveButtons
                                        label={name}
                                        position={position}
                                        count={options.length}
                                        onMove={(target) =>
                                            onChange(
                                                moveItem(
                                                    options,
                                                    position,
                                                    target,
                                                ),
                                            )
                                        }
                                    />
                                    <Input
                                        className="min-w-32 flex-1"
                                        aria-label={`Name of option ${position + 1}`}
                                        aria-describedby={errorId}
                                        aria-invalid={error ? true : undefined}
                                        value={option.label}
                                        onChange={(event) =>
                                            change(option.id, {
                                                label: event.target.value,
                                            })
                                        }
                                        maxLength={100}
                                        autoFocus={option.id === addedId}
                                        required
                                    />
                                    <Input
                                        type="color"
                                        className="w-12 p-1"
                                        aria-label={`Colour of ${name}`}
                                        value={option.colour ?? FIRST_COLOUR}
                                        onChange={(event) =>
                                            change(option.id, {
                                                colour: event.target.value,
                                            })
                                        }
                                        style={{
                                            opacity: option.colour ? 1 : 0.35,
                                        }}
                                    />
                                    {option.colour && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-8"
                                            aria-label={`Remove the colour of ${name}`}
                                            onClick={() =>
                                                change(option.id, {
                                                    colour: null,
                                                })
                                            }
                                        >
                                            <X aria-hidden="true" />
                                        </Button>
                                    )}
                                    {option.value === null ? (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-8"
                                            aria-label={`Remove ${name}`}
                                            onClick={() => {
                                                addButton.current?.focus();
                                                onChange(
                                                    options.filter(
                                                        ({ id }) =>
                                                            id !== option.id,
                                                    ),
                                                );
                                            }}
                                        >
                                            <Trash2 aria-hidden="true" />
                                        </Button>
                                    ) : (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                change(option.id, {
                                                    archived: !option.archived,
                                                })
                                            }
                                        >
                                            {option.archived
                                                ? 'Restore'
                                                : 'Archive'}
                                            <span className="sr-only">
                                                {' '}
                                                {name}
                                            </span>
                                        </Button>
                                    )}
                                </div>
                                {option.archived && (
                                    <p className="text-xs text-muted-foreground">
                                        Archived: it can no longer be chosen,
                                        but records that have it keep it.
                                    </p>
                                )}
                                <InputError id={errorId} message={error} />
                            </li>
                        );
                    })}
                </ul>
            )}

            <InputError role="alert" message={listError} />

            <Button
                ref={addButton}
                type="button"
                variant="outline"
                size="sm"
                className="justify-self-start"
                disabled={options.length >= MAX_OPTIONS}
                onClick={add}
            >
                <Plus aria-hidden="true" />
                Add an option
            </Button>
        </fieldset>
    );
}
