import { search as searchItems } from '@/routes/catalogue/items';
import { FormField } from '@/components/admin/form-field';
import { SearchCombobox } from '@/components/search-combobox';
import { useCurrency } from '@/hooks/use-currency';
import { useTypedSearch } from '@/hooks/use-typed-search';
import { stockText } from '@/lib/catalogue';
import { formatMoney } from '@/lib/money';
import type { CatalogueLineItem } from '@/types';

/**
 * Finds offered catalogue items by name or SKU. The text box stays ready for
 * the next item after one is chosen.
 */
export function CatalogueItemSearch({
    onPick,
}: {
    onPick: (item: CatalogueLineItem) => void;
}) {
    const currency = useCurrency();
    const { text, response, status, search } = useTypedSearch<{
        items: CatalogueLineItem[];
    }>((term) => searchItems({ query: { search: term } }));
    const options = (response?.items ?? []).map((item) => ({
        key: String(item.id),
        title: item.name,
        detail: [
            item.sku,
            formatMoney(item.sellPrice, currency),
            item.stock && stockText(item.stock),
        ]
            .filter(Boolean)
            .join(' · '),
        item,
    }));

    return (
        <FormField id="catalogue-search" label="Add from the catalogue">
            <SearchCombobox
                id="catalogue-search"
                noun="item"
                placeholder="Name or SKU"
                text={text}
                options={options}
                status={status}
                onSearch={search}
                onPick={({ item }) => {
                    onPick(item);
                    search('');
                }}
            />
        </FormField>
    );
}
