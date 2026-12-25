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
