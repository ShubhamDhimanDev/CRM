import type {
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from './custom-fields';
import type { ListPageProps } from './lists';
import type { TaxRate } from './platform';

/** An offered item for a new quote line (`ItemDetails::forLine`). */
export type CatalogueLineItem = {
    id: number;
    type: string;
    sku: string | null;
    name: string;
    /** What a line starts with; without it, the name. */
    description: string | null;
    unit: string | null;
    sellPrice: string;
    /** Only for users who may see cost prices. */
    costPrice?: string | null;
    taxRateKey: string | null;
};

export type CatalogueItemType = 'product' | 'service';

/** An item on its page (`ItemDetails::handle`). */
export type CatalogueItemDetails = Omit<CatalogueLineItem, 'type'> & {
    type: CatalogueItemType;
    status: 'active' | 'off' | 'archived';
    isActive: boolean;
    archivedAt: string | null;
    createdAt: string | null;
    updatedAt: string | null;
    updatedBy: string | null;
    customFields: CustomFieldFormValues;
};

export type CatalogueTax = {
    /** The active rates, and an archived one the item still has. */
    rates: TaxRate[];
    defaultRateKey: string;
    /** What the tax is called, such as "GST". */
    label: string;
    pricesIncludeTax: boolean;
};

export type PriceTarget = 'sell' | 'cost';

export type PriceOperation = 'percent' | 'amount' | 'set';

/** The latest bulk price change (`LatestPriceChange`). */
export type PriceChange = {
    id: number;
    target: { value: PriceTarget; label: string };
    operation: { value: PriceOperation; label: string };
    /** Null for a cost price the user may not see. */
    value: string | null;
    status: {
        value: 'queued' | 'running' | 'completed' | 'failed';
        label: string;
    };
    isOpen: boolean;
    canResume: boolean;
    failureReason: string | null;
    counts: { total: number; processed: number; changed: number };
    startedBy: string;
    startedAt: string | null;
    finishedAt: string | null;
};

/** What a bulk price change would do; nothing is changed yet. */
export type PriceChangePreview = {
    count: number;
    /** Items whose new price would be below zero, so they keep theirs. */
    keptCount: number;
    /** The first of them by name; without a new price it keeps the old one. */
    changes: {
        id: number;
        name: string;
        sku: string | null;
        price: string | null;
        newPrice: string | null;
    }[];
    /** Goes back with the change, so the server knows what was previewed. */
    previousChangeId: number | null;
};

type CatalogueAbilities = { update: boolean; viewCost: boolean };

export type CatalogueIndexPageProps = ListPageProps & {
    customFieldLayout: CustomFieldLayoutItem[];
    tax: CatalogueTax;
    /** The key of the importer the user may use, if any. */
    importer: string | null;
    /** Null without the right to change prices, or before the first change. */
    priceChange: PriceChange | null;
    can: CatalogueAbilities & { export: boolean };
};

export type CatalogueShowPageProps = {
    item: CatalogueItemDetails;
    customFieldLayout: CustomFieldLayoutItem[];
    tax: CatalogueTax;
    can: CatalogueAbilities;
};
