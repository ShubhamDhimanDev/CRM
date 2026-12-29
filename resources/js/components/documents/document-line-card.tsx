import { useSortable } from '@dnd-kit/sortable';
import { GripVertical, Trash2 } from 'lucide-react';
import { FormField } from '@/components/admin/form-field';
import { StockNote } from '@/components/catalogue/stock-note';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { MoneyField } from '@/components/money-field';
import { DiscountFields } from '@/components/documents/discount-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';
import { shortDecimal } from '@/lib/money';
import type { DocumentLineValues } from '@/lib/document-builder';
import { cn } from '@/lib/utils';
import type { DocumentLineTotals, DocumentTaxChoices } from '@/types';

type Props = {
    line: DocumentLineValues;
    /** Its place in the document, from 1. */
    number: number;
    currency: string;
    tax: DocumentTaxChoices;
    totals: DocumentLineTotals | undefined;
    isUpdating: boolean;
    seesCost: boolean;
    /** How many the whole document has of the item; without it no stock shows. */
    wanted?: number;
    canMove: boolean;
    /** By the key of the line, such as `new-3.quantity`. */
    errors: Record<string, string>;
    onChange: (changes: Partial<DocumentLineValues>) => void;
    onRemove: () => void;
};

/** The ids the page moves the focus to. */
export const lineFieldId = (lineKey: string, field: string) =>
    `line-${lineKey}-${field}`;

/** One line of the form of a quote or invoice. */
export function DocumentLineCard({
    line,
    number,
    currency,
    tax,
    totals,
    isUpdating,
    seesCost,
    wanted,
    canMove,
    errors,
    onChange,
    onRemove,
}: Props) {
    const {
        attributes,
        listeners,
        setNodeRef,
        setActivatorNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id: line.key, disabled: !canMove });
    const labelContext = `line ${number}`;
    const field = (name: string) => ({
        id: lineFieldId(line.key, name),
        labelContext,
        error: fieldError(errors, `${line.key}.${name}`),
    });
    const control = (name: string) => {
        const { id, error } = field(name);

        return controlProps(id, error);
    };

    return (
        <li
            ref={setNodeRef}
            aria-label={`Line ${number}`}
            style={{
                transform: transform
                    ? `translate3d(${transform.x}px, ${transform.y}px, 0)`
                    : undefined,
                transition,
            }}
            className={cn(
                'space-y-4 panel p-3 sm:p-4',
                isDragging && 'relative z-10 shadow-md',
            )}
        >
            <div className="flex items-center gap-2">
                <Button
                    ref={setActivatorNodeRef}
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8 shrink-0 cursor-grab touch-none"
                    disabled={!canMove}
                    {...attributes}
                    {...listeners}
                    aria-label={`Move line ${number}`}
                >
                    <GripVertical aria-hidden="true" />
                </Button>
                <p className="min-w-0 flex-1 truncate text-sm text-muted-foreground">
                    Line {number}
                    {line.sku && ` · ${line.sku}`}
                </p>
                <Button
                    id={lineFieldId(line.key, 'remove')}
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8 shrink-0"
                    aria-label={`Remove line ${number}`}
                    onClick={onRemove}
                >
                    <Trash2 aria-hidden="true" />
                </Button>
            </div>

            <InputError
                role="alert"
                message={fieldError(errors, `${line.key}.catalogue_item_id`)}
            />

            <FormField {...field('description')} label="Description">
                <Textarea
                    {...control('description')}
                    className="min-h-10"
                    maxLength={2000}
                    required
                    value={line.description}
                    onChange={(event) =>
                        onChange({ description: event.target.value })
                    }
                />
            </FormField>

            <div className="grid grid-cols-2 items-start gap-4 lg:grid-cols-4">
                <FormField {...field('quantity')} label="Quantity">
                    <Input
                        {...control('quantity')}
                        inputMode="decimal"
                        maxLength={30}
                        required
                        value={line.quantity}
                        onChange={(event) =>
                            onChange({ quantity: event.target.value })
                        }
                    />
                    {line.stock && wanted !== undefined && (
                        <StockNote stock={line.stock} wanted={wanted} />
                    )}
                </FormField>
                <FormField {...field('unit')} label="Unit">
                    <Input
                        {...control('unit')}
                        maxLength={20}
                        value={line.unit}
                        onChange={(event) =>
                            onChange({ unit: event.target.value })
                        }
                    />
                </FormField>
                <MoneyField
                    {...field('unit_price')}
                    label="Price"
                    currency={currency}
                    required
                    value={line.unit_price}
                    onChange={(unit_price) => onChange({ unit_price })}
                />
                <FormField {...field('tax_rate_key')} label={tax.label}>
                    <Select
                        value={line.tax_rate_key}
                        onValueChange={(tax_rate_key) =>
                            onChange({ tax_rate_key })
                        }
                    >
                        <SelectTrigger
                            {...control('tax_rate_key')}
                            className="w-full"
                        >
                            <SelectValue placeholder="Choose a rate" />
                        </SelectTrigger>
                        <SelectContent>
                            {tax.rates.map((rate) => (
                                <SelectItem key={rate.key} value={rate.key}>
                                    {rate.name} ({shortDecimal(rate.percent)}%)
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                {seesCost && (
                    <MoneyField
                        {...field('cost_price')}
                        label="Cost"
                        currency={currency}
                        value={line.cost_price}
                        onChange={(cost_price) => onChange({ cost_price })}
                    />
                )}
                <DiscountFields
                    id={lineFieldId(line.key, 'line')}
                    labelContext={labelContext}
                    currency={currency}
                    values={line}
                    typeError={field('discount_type').error}
                    valueError={field('discount_value').error}
                    onChange={onChange}
                />
            </div>

            {totals?.promotion && (
                <p className={cn('text-sm', isUpdating && 'opacity-60')}>
                    <span className="text-muted-foreground">Promotion: </span>
                    {totals.promotion}{' '}
                    <Money amount={`-${totals.discount}`} currency={currency} />
                </p>
            )}

            {totals && (
                <p
                    className={cn(
                        'text-right text-sm',
                        isUpdating && 'opacity-60',
                    )}
                >
                    <span className="text-muted-foreground">
                        Total with {tax.label}:{' '}
                    </span>
                    <span className="font-medium">
                        <Money amount={totals.total} currency={currency} />
                    </span>
                </p>
            )}
        </li>
    );
}
