import { Plus, Trash2 } from 'lucide-react';
import { useRef } from 'react';
import { FormField } from '@/components/admin/form-field';
import { MoveButtons } from '@/components/admin/move-buttons';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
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
import { moveItem } from '@/lib/move-item';
import type { FieldTargetGroup } from '@/types';

/** A row of the editor; `id` only tells the rows apart. */
export type EditedFormField = {
    id: number;
    name: string;
    target: string;
    label: string;
    required: boolean;
};

type Props = {
    fields: EditedFormField[];
    targets: FieldTargetGroup[];
    errors: object;
    /** Whether the CRM shows the form, with a label and required mark. */
    isShown: boolean;
    onChange: (fields: EditedFormField[]) => void;
};

/** `contact.first_name` becomes `first_name`, `cf.size` `size`. */
function nameFor(target: string): string {
    return target.slice(target.indexOf('.') + 1);
}

/**
 * The fields of a form or ad platform and where each goes. Their order is
 * the order on the form.
 */
export function FormFieldsEditor({
    fields,
    targets,
    errors,
    isShown,
    onChange,
}: Props) {
    const addButton = useRef<HTMLButtonElement>(null);
    const options = targets.flatMap((group) => group.options);
    const mapError =
        fieldError(errors, 'field_map') ?? fieldError(errors, 'fields');

    function change(id: number, values: Partial<EditedFormField>) {
        onChange(
            fields.map((field) =>
                field.id === id ? { ...field, ...values } : field,
            ),
        );
    }

    /** A field without a name of its own is called after its target. */
    function changeTarget(field: EditedFormField, target: string) {
        // An ad platform names its questions itself.
        const isOwnName =
            field.name !== '' &&
            (!isShown || field.name !== nameFor(field.target));

        change(field.id, {
            target,
            name: isOwnName ? field.name : nameFor(target),
        });
    }

    function add() {
        const id = Math.max(0, ...fields.map((field) => field.id)) + 1;

        onChange([
            ...fields,
            { id, name: '', target: '', label: '', required: false },
        ]);
    }

    return (
        <section className="space-y-3" aria-labelledby="form-fields">
            <div className="space-y-1">
                <h3 id="form-fields" className="font-medium">
                    Fields
                </h3>
                <p className="text-sm text-muted-foreground">
                    {isShown
                        ? 'What the form asks, in this order, and where each answer goes. Campaign details are filled in without a field.'
                        : 'The questions of the form and where each answer goes. The answer to a question you remove is not taken over.'}
                </p>
            </div>

            <ol className="space-y-3">
                {fields.map((field, index) => {
                    const id = `form-field-${field.id}`;
                    const context =
                        !isShown && field.label !== ''
                            ? field.label
                            : `field ${index + 1}`;
                    const targetLabel = options.find(
                        ({ value }) => value === field.target,
                    )?.label;
                    const nameError = fieldError(
                        errors,
                        `fields.${index}.name`,
                    );
                    const targetError = fieldError(
                        errors,
                        `fields.${index}.target`,
                    );
                    const labelError = fieldError(
                        errors,
                        `fields.${index}.label`,
                    );

                    return (
                        <li
                            key={field.id}
                            className="grid gap-4 rounded-lg border p-3"
                        >
                            {!isShown && field.label !== '' && (
                                <p className="text-sm font-medium break-words">
                                    {field.label}
                                </p>
                            )}
                            <div className="grid items-start gap-4 sm:grid-cols-2">
                                <FormField
                                    id={`${id}-target`}
                                    label="Goes to"
                                    labelContext={context}
                                    error={targetError}
                                >
                                    <Select
                                        value={field.target}
                                        onValueChange={(target) =>
                                            changeTarget(field, target)
                                        }
                                    >
                                        <SelectTrigger
                                            {...controlProps(
                                                `${id}-target`,
                                                targetError,
                                            )}
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Choose a place" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {targets.map((group) => (
                                                <SelectGroup key={group.label}>
                                                    <SelectLabel>
                                                        {group.label}
                                                    </SelectLabel>
                                                    {group.options.map(
                                                        ({ value, label }) => (
                                                            <SelectItem
                                                                key={value}
                                                                value={value}
                                                            >
                                                                {label}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectGroup>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <FormField
                                    id={`${id}-name`}
                                    label="Field name"
                                    labelContext={context}
                                    error={nameError}
                                >
                                    <Input
                                        {...controlProps(
                                            `${id}-name`,
                                            nameError,
                                        )}
                                        value={field.name}
                                        onChange={(event) =>
                                            change(field.id, {
                                                name: event.target.value,
                                            })
                                        }
                                        maxLength={150}
                                        spellCheck={false}
                                        // The platform sends the answer under this name.
                                        readOnly={
                                            !isShown && field.label !== ''
                                        }
                                        required
                                    />
                                </FormField>
                                {isShown && (
                                    <FormField
                                        id={`${id}-label`}
                                        label="Label on the form (optional)"
                                        labelContext={context}
                                        error={labelError}
                                        className="sm:col-span-2"
                                    >
                                        <Input
                                            {...controlProps(
                                                `${id}-label`,
                                                labelError,
                                            )}
                                            value={field.label}
                                            placeholder={targetLabel}
                                            onChange={(event) =>
                                                change(field.id, {
                                                    label: event.target.value,
                                                })
                                            }
                                            maxLength={150}
                                        />
                                    </FormField>
                                )}
                            </div>
                            <div className="flex items-center gap-2">
                                <div className="flex-1">
                                    {isShown && (
                                        <label className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                checked={field.required}
                                                onCheckedChange={(checked) =>
                                                    change(field.id, {
                                                        required:
                                                            checked === true,
                                                    })
                                                }
                                            />
                                            Must be filled in
                                            <span className="sr-only">
                                                {' '}
                                                ({context})
                                            </span>
                                        </label>
                                    )}
                                </div>
                                {isShown && fields.length > 1 && (
                                    <MoveButtons
                                        label={field.name || context}
                                        position={index}
                                        count={fields.length}
                                        onMove={(target) =>
                                            onChange(
                                                moveItem(fields, index, target),
                                            )
                                        }
                                    />
                                )}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-8"
                                    aria-label={`Remove ${isShown ? field.name || context : context}`}
                                    onClick={() => {
                                        onChange(
                                            fields.filter(
                                                (other) =>
                                                    other.id !== field.id,
                                            ),
                                        );
                                        addButton.current?.focus();
                                    }}
                                >
                                    <Trash2 aria-hidden="true" />
                                </Button>
                            </div>
                        </li>
                    );
                })}
            </ol>

            <InputError role="alert" message={mapError} />
            <Button
                ref={addButton}
                type="button"
                variant="outline"
                size="sm"
                onClick={add}
            >
                <Plus aria-hidden="true" />
                Add a field
            </Button>
        </section>
    );
}
