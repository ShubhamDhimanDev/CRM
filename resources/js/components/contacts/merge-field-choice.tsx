import { CustomFieldValue } from '@/components/custom-fields/custom-field-values';
import { ListCell } from '@/components/data-table/list-cell';
import InputError from '@/components/input-error';
import type { MergeField, MergeValue } from '@/lib/contact-merge';
import { cn } from '@/lib/utils';

function Value({ value }: { value: MergeValue }) {
    if (value.custom) {
        const { field, value: customValue } = value.custom;
        // Without links: a click on the value chooses it.
        const isLink = ['link', 'email', 'phone'].includes(field.display);

        return (
            <CustomFieldValue
                field={isLink ? { ...field, display: 'text' } : field}
                value={customValue}
            />
        );
    }

    if (value.lines.length === 0) {
        return <ListCell type="text" value={null} />;
    }

    return value.lines.map((line) => (
        <span key={line} className="block">
            {line}
        </span>
    ));
}

/** One field of both contacts; the user picks the value to keep. */
export function MergeFieldChoice({
    field,
    keptSide,
    chosenSide,
    error,
    onChoose,
}: {
    field: MergeField;
    /** The contact that stays. */
    keptSide: 0 | 1;
    chosenSide: 0 | 1;
    error?: string;
    onChoose: (side: 0 | 1) => void;
}) {
    const id = `merge-${field.group}-${field.name}`;

    if (field.isSame) {
        return (
            <div className="space-y-2 text-sm">
                <p className="font-medium">{field.label}</p>
                <div className="panel-empty px-3 py-2 break-words">
                    <Value value={field.sides[keptSide]} />
                    <p className="text-muted-foreground">
                        The same on both contacts
                    </p>
                </div>
            </div>
        );
    }

    return (
        <fieldset className="min-w-0 space-y-2 text-sm">
            <legend className="font-medium">{field.label}</legend>
            <div className="grid grid-cols-2 gap-2 sm:gap-4">
                {([0, 1] as const).map((side) => (
                    <label
                        key={side}
                        className={cn(
                            'flex min-w-0 cursor-pointer items-start gap-2 rounded-xl border border-input bg-card px-3.5 py-2.5 has-focus-visible:ring-2 has-focus-visible:ring-ring',
                            chosenSide === side && 'border-primary bg-muted',
                        )}
                    >
                        <input
                            type="radio"
                            name={id}
                            className="mt-0.5 size-4 shrink-0 accent-primary"
                            checked={chosenSide === side}
                            onChange={() => onChoose(side)}
                            aria-invalid={
                                error && chosenSide === side ? true : undefined
                            }
                            aria-describedby={error ? `${id}-error` : undefined}
                        />
                        <span className="min-w-0 break-words">
                            <span className="sr-only">
                                {side === keptSide
                                    ? 'Contact that stays:'
                                    : 'Other contact:'}{' '}
                            </span>
                            <Value value={field.sides[side]} />
                        </span>
                    </label>
                ))}
            </div>
            <InputError id={`${id}-error`} message={error} />
        </fieldset>
    );
}
