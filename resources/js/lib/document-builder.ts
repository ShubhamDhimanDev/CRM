import { editableAmount, shortDecimal } from '@/lib/money';
import type {
    CatalogueLineItem,
    DiscountType,
    DocumentLine,
    DocumentTaxChoices,
    DocumentTotals,
    ItemStock,
} from '@/types';

export type DiscountValues = {
    discount_type: DiscountType | null;
    discount_value: string;
};

/** A line as it stands in the builder. */
export type DocumentLineValues = DiscountValues & {
    /** Names the line in the browser, also before it is saved. */
    key: string;
    id: number | null;
    catalogue_item_id: number | null;
    sku: string | null;
    description: string;
    quantity: string;
    unit: string;
    unit_price: string;
    cost_price: string;
    tax_rate_key: string;
    /** Shown on the line, never sent. */
    stock: ItemStock | null;
};

/** The texts around the lines, such as the terms of a quote. */
export type DocumentTexts = Record<string, string>;

/** Everything the form of a quote or invoice edits. */
export type DocumentValues<TTexts extends DocumentTexts = DocumentTexts> =
    DiscountValues & {
        texts: TTexts;
        lines: DocumentLineValues[];
        /** Undefined for documents without promotions. */
        applies_promotions?: boolean;
    };

/** What the server sends of a document that can be edited. */
export type EditableDocument = {
    discountType: DiscountType | null;
    discountValue: string | null;
    lines: DocumentLine[];
    totals: DocumentTotals;
    appliesPromotions?: boolean;
};

let newLines = 0;

const newKey = () => `new-${++newLines}`;

export const savedLineKey = (id: number) => `saved-${id}`;

/** What the server sent, ready for the text boxes. */
export function documentValues<TTexts extends DocumentTexts>(
    document: EditableDocument,
    texts: TTexts,
): DocumentValues<TTexts> {
    return {
        texts,
        applies_promotions: document.appliesPromotions,
        discount_type: document.discountType,
        discount_value: discountText(
            document.discountType,
            document.discountValue,
        ),
        lines: document.lines.map((line) => ({
            key: savedLineKey(line.id),
            id: line.id,
            catalogue_item_id: line.catalogueItemId,
            sku: line.sku,
            description: line.description,
            quantity: shortDecimal(line.quantity),
            unit: line.unit ?? '',
            unit_price: editableAmount(line.unitPrice),
            cost_price: editableAmount(line.costPrice ?? null),
            tax_rate_key: line.taxRateKey,
            stock: line.stock ?? null,
            discount_type: line.discountType,
            discount_value: discountText(line.discountType, line.discountValue),
        })),
    };
}

function discountText(type: DiscountType | null, value: string | null): string {
    return type === 'percent' && value !== null
        ? shortDecimal(value)
        : editableAmount(value);
}

/** A line to write by hand. */
export function freeLine(tax: DocumentTaxChoices): DocumentLineValues {
    return {
        key: newKey(),
        id: null,
        catalogue_item_id: null,
        sku: null,
        description: '',
        quantity: '1',
        unit: '',
        unit_price: '',
        cost_price: '',
        tax_rate_key: tax.defaultRateKey,
        stock: null,
        discount_type: null,
        discount_value: '',
    };
}

/**
 * A line that starts with what the catalogue says of the item. A tax rate
 * that is no longer offered is left open, because only a person can say
 * which one replaces it.
 */
export function itemLine(
    item: CatalogueLineItem,
    tax: DocumentTaxChoices,
): DocumentLineValues {
    const rateKey = item.taxRateKey ?? tax.defaultRateKey;
    const isOffered = tax.rates.some(
        ({ key, archived }) => key === rateKey && !archived,
    );

    return {
        ...freeLine(tax),
        catalogue_item_id: item.id,
        sku: item.sku,
        description: item.description ?? item.name,
        unit: item.unit ?? '',
        unit_price: editableAmount(item.sellPrice),
        cost_price: editableAmount(item.costPrice ?? null),
        tax_rate_key: isOffered ? rateKey : '',
        stock: item.stock,
    };
}

/**
 * How many of each item the lines ask for together, to hold against what is
 * on hand. A quantity that is not a number yet counts for nothing.
 */
export function quantitiesByItem(
    lines: DocumentLineValues[],
): Map<number, number> {
    const quantities = new Map<number, number>();

    for (const { catalogue_item_id: item, quantity } of lines) {
        if (item !== null) {
            quantities.set(
                item,
                (quantities.get(item) ?? 0) + (Number(quantity) || 0),
            );
        }
    }

    return quantities;
}

/** What a request sends. Someone who may not see cost prices sends none. */
export function documentPayload(values: DocumentValues, seesCost: boolean) {
    return {
        ...values.texts,
        discount_type: values.discount_type,
        discount_value: values.discount_value,
        ...(values.applies_promotions !== undefined && {
            applies_promotions: values.applies_promotions,
        }),
        lines: values.lines.map(
            ({ key: _key, stock: _stock, cost_price, ...line }) => ({
                ...line,
                ...(seesCost && { cost_price }),
            }),
        ),
    };
}

/**
 * The same for the totals while someone types: a line without its quantity
 * or price yet counts for nothing, and so does a discount without its value.
 */
export function previewPayload(values: DocumentValues, seesCost: boolean) {
    const lines = values.lines.map((line) => {
        const isUnfinished =
            line.quantity.trim() === '' || line.unit_price.trim() === '';

        return {
            ...line,
            ...(isUnfinished && { quantity: '1', unit_price: '0' }),
            ...startedDiscount(line, !isUnfinished),
        };
    });

    return documentPayload(
        { ...values, ...startedDiscount(values, true), lines },
        seesCost,
    );
}

function startedDiscount(values: DiscountValues, counts: boolean) {
    return counts && values.discount_value.trim() !== ''
        ? {
              discount_type: values.discount_type,
              discount_value: values.discount_value,
          }
        : { discount_type: null, discount_value: '' };
}

/** Equal for two states with the same content, saved or not. */
export function fingerprint(values: DocumentValues): string {
    return JSON.stringify({
        ...values,
        lines: values.lines.map(({ id: _id, ...line }) => line),
    });
}

/**
 * Server errors by the key of the line instead of its position
 * (`new-3.quantity`), so they stay with their line when it moves.
 */
export function errorsByLine(
    errors: Record<string, string>,
    lines: DocumentLineValues[],
): Record<string, string> {
    return Object.fromEntries(
        Object.entries(errors).map(([path, message]) => {
            const [, position, field] = /^lines\.(\d+)\.(.+)$/.exec(path) ?? [];
            const line = lines.at(Number(position));

            return [line && field ? `${line.key}.${field}` : path, message];
        }),
    );
}
