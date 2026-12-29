import { DiscountFields } from '@/components/documents/discount-fields';
import { DocumentTotals } from '@/components/documents/document-totals';
import { Checkbox } from '@/components/ui/checkbox';
import type { DocumentBuilder } from '@/hooks/use-document-builder';
import { fieldError } from '@/lib/form-errors';

type Props = {
    builder: DocumentBuilder;
    /** Such as "whole quote", for screen readers. */
    labelContext: string;
    currency: string;
    taxLabel: string;
};

/** The discount on a whole draft next to its totals. */
export function DocumentDiscountTotals({
    builder,
    labelContext,
    currency,
    taxLabel,
}: Props) {
    const { calculation, errors, values } = builder;

    return (
        <section
            aria-labelledby="document-totals"
            className="grid gap-6 panel p-5 sm:grid-cols-2 md:p-6"
        >
            <div className="space-y-4">
                <h2 id="document-totals" className="text-xl font-medium">
                    Discount and totals
                </h2>
                <div className="grid grid-cols-2 items-start gap-4">
                    <DiscountFields
                        id="document"
                        labelContext={labelContext}
                        currency={currency}
                        values={values}
                        typeError={fieldError(errors, 'discount_type')}
                        valueError={fieldError(errors, 'discount_value')}
                        onChange={builder.changeDiscount}
                    />
                </div>
                {values.applies_promotions !== undefined && (
                    <div className="space-y-1">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={values.applies_promotions}
                                onCheckedChange={(checked) =>
                                    builder.changePromotions(checked === true)
                                }
                            />
                            Apply promotions
                        </label>
                        <p className="text-sm text-muted-foreground">
                            A discount you enter yourself takes the place of a
                            promotion.
                        </p>
                    </div>
                )}
            </div>
            <DocumentTotals
                totals={calculation.totals}
                currency={currency}
                taxLabel={taxLabel}
                isUpdating={calculation.status !== 'current'}
            />
        </section>
    );
}
