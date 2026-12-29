import { formatMoney, shortDecimal } from '@/lib/money';
import type {
    CatalogueItemType,
    CatalogueTax,
    InstallCurrency,
    ItemStock,
    PriceOperation,
    Promotion,
    TaxRate,
} from '@/types';

export const itemTypes: { value: CatalogueItemType; label: string }[] = [
    { value: 'product', label: 'Product' },
    { value: 'service', label: 'Service' },
];

/** Whether the prices of the catalogue have the tax in them. */
export function taxBasis(tax: CatalogueTax): string {
    return tax.pricesIncludeTax
        ? `Prices include ${tax.label}.`
        : `Prices do not include ${tax.label}.`;
}

export function taxRateName({ name, percent, archived }: TaxRate): string {
    return `${name} (${shortDecimal(percent)}%)${archived ? ', archived' : ''}`;
}

/** The choice for items without a rate of their own. */
export function defaultRateName(tax: CatalogueTax): string {
    const rate = tax.rates.find(({ key }) => key === tax.defaultRateKey);

    return rate ? `Default rate: ${taxRateName(rate)}` : 'Default rate';
}

/** How many are on hand, in words: "3 in stock". */
export function stockText({ onHand }: ItemStock): string {
    const quantity = shortDecimal(onHand);

    return Number(onHand) < 0
        ? `${quantity} in stock (more sold than counted)`
        : `${quantity} in stock`;
}

/** What a promotion gives: "Buy 4, pay for 3". */
export function describePromotion(
    promotion: Promotion,
    currency: InstallCurrency | null,
): string {
    switch (promotion.kind) {
        case 'buy_pay':
            return `Buy ${promotion.buyQuantity}, pay for ${promotion.payQuantity}`;
        case 'amount_off':
            return `${formatMoney(promotion.amountOff ?? '0', currency)} off each`;
        case 'first_order':
            return `${shortDecimal(promotion.percent ?? '0')}% off a first order`;
    }
}

/** A bulk price change in words: "Sell price: lower by 5%". */
export function describePriceChange(
    target: string,
    operation: PriceOperation,
    value: string | null,
    currency: InstallCurrency | null,
): string {
    if (value === null) {
        return target;
    }

    const direction = value.startsWith('-') ? 'lower' : 'raise';
    const size = value.replace(/^-/, '');

    switch (operation) {
        case 'set':
            return `${target}: set to ${formatMoney(value, currency)}`;
        case 'percent':
            return `${target}: ${direction} by ${shortDecimal(size)}%`;
        case 'amount':
            return `${target}: ${direction} by ${formatMoney(size, currency)}`;
    }
}

/**
 * How a bulk change works out prices, as the dialog offers it. Lowering is a
 * choice of its own: many phones show no minus key for amounts.
 */
export const priceMethods = {
    raise_percent: {
        label: 'Raise by a percentage',
        operation: 'percent',
        isLower: false,
    },
    lower_percent: {
        label: 'Lower by a percentage',
        operation: 'percent',
        isLower: true,
    },
    raise_amount: {
        label: 'Raise by an amount',
        operation: 'amount',
        isLower: false,
    },
    lower_amount: {
        label: 'Lower by an amount',
        operation: 'amount',
        isLower: true,
    },
    set: {
        label: 'Set to a fixed price',
        operation: 'set',
        isLower: false,
    },
} as const satisfies Record<
    string,
    { label: string; operation: PriceOperation; isLower: boolean }
>;

export type PriceMethod = keyof typeof priceMethods;

export function isPriceMethod(value: string | null): value is PriceMethod {
    return value !== null && value in priceMethods;
}
