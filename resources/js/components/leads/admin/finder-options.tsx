import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { controlProps, errorWithin } from '@/lib/form-errors';
import type { LeadSourcePageProps } from '@/types';

type Props = {
    options: LeadSourcePageProps['finder'];
    isOn: boolean;
    /** Keys of the chosen details, in the order visitors see them. */
    fields: string[];
    showsPrices: boolean;
    errors: Record<string, string | undefined>;
    onToggle: (isOn: boolean) => void;
    onFieldsChange: (fields: string[]) => void;
    onPricesChange: (showsPrices: boolean) => void;
};

/** Lets visitors look for products above a website form. */
export function FinderOptions({
    options,
    isOn,
    fields,
    showsPrices,
    errors,
    onToggle,
    onFieldsChange,
    onPricesChange,
}: Props) {
    const fieldsError = errorWithin(errors, 'finder_fields');

    return (
        <section className="grid gap-6" aria-labelledby="source-finder-heading">
            <h3 id="source-finder-heading" className="font-medium">
                Product finder
            </h3>
            <div className="grid gap-2">
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        {...controlProps('source-finder', errors.finder)}
                        checked={isOn}
                        onCheckedChange={(checked) =>
                            onToggle(checked === true)
                        }
                    />
                    Let visitors look for products above the form
                </label>
                <p
                    id="source-finder-description"
                    className="text-sm text-muted-foreground"
                >
                    They find the active products of your catalogue and choose
                    the ones they want. The lead then says which. Everybody on
                    the website sees the names and the details below, never cost
                    prices or stock. Works with the code for the website.
                    {!options.isAvailable &&
                        ' The catalogue is switched off, so visitors only see the form now.'}
                </p>
                <InputError id="source-finder-error" message={errors.finder} />
            </div>
            {isOn && (
                <>
                    <fieldset className="grid gap-3">
                        <legend className="mb-3 text-sm font-medium">
                            Visitors choose by (at most {options.maxFields})
                        </legend>
                        {options.fields.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                Visitors search by name. Add custom fields to
                                catalogue items, such as a brand or size, to let
                                them choose by those.
                            </p>
                        )}
                        {options.fields.map(({ value, label }) => (
                            <label
                                key={value}
                                className="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    checked={fields.includes(value)}
                                    disabled={
                                        !fields.includes(value) &&
                                        fields.length >= options.maxFields
                                    }
                                    onCheckedChange={(checked) =>
                                        onFieldsChange(
                                            checked === true
                                                ? [...fields, value]
                                                : fields.filter(
                                                      (key) => key !== value,
                                                  ),
                                        )
                                    }
                                />
                                {label}
                                {fields.includes(value) &&
                                    fields.length > 1 && (
                                        <span className="text-muted-foreground">
                                            shown as number{' '}
                                            {fields.indexOf(value) + 1}
                                        </span>
                                    )}
                            </label>
                        ))}
                        <p className="text-sm text-muted-foreground">
                            A search by name is always there. The answer also
                            fills the deal&apos;s custom field with the same
                            key.
                        </p>
                        <InputError message={fieldsError} />
                    </fieldset>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={showsPrices}
                            onCheckedChange={(checked) =>
                                onPricesChange(checked === true)
                            }
                        />
                        Show the sell prices to visitors
                    </label>
                </>
            )}
        </section>
    );
}
