<?php

namespace App\Modules\Catalogue\Queries;

use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Queries\CustomFieldQuery;
use App\Modules\Platform\Queries\FullTextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds products by their details, such as a size and a brand, for visitors
 * of a website (DES-0032). Only products that are offered: no services, and
 * nothing switched off or archived. The caller decides what of an item is
 * shown, and checks that the module is on.
 */
class ProductFinder
{
    /**
     * A shorter text would find nearly everything.
     */
    public const int WORDS_MIN = 2;

    private const int CHOICES_MAX = 500;

    public function __construct(
        private readonly CustomFields $customFields,
        private readonly CustomFieldQuery $customFieldQuery,
        private readonly ItemSearch $itemSearch,
    ) {}

    /**
     * The details visitors can choose by: those with one text or option.
     *
     * @return array<string, CustomField>
     */
    public function fields(): array
    {
        $fields = [];

        foreach ($this->customFields->definitions(CatalogueItem::ALIAS) as $field) {
            if ($field->fieldType()->storage() === CustomFieldStorage::String) {
                $fields[$field->key] = $field;
            }
        }

        return $fields;
    }

    /**
     * What can still be chosen in each field, given the choices in the
     * others, so that a visitor does not end up with nothing.
     *
     * @param  list<string>  $keys  Keys of `fields()`
     * @param  array<string, string>  $chosen  Values by key
     * @return array<string, list<array{value: string, label: string}>>
     */
    public function choices(array $keys, array $chosen = []): array
    {
        $fields = $this->fields();
        $choices = [];

        foreach ($keys as $key) {
            $field = $fields[$key] ?? null;

            if ($field !== null) {
                $choices[$key] = $this->choicesOf($field, $this->matching(array_diff_key($chosen, [$key => true])));
            }
        }

        return $choices;
    }

    /**
     * @param  array<string, string>  $chosen  Values by key of `fields()`
     * @return array{total: int, items: Collection<int, CatalogueItem>}
     */
    public function find(array $chosen, string $words, int $limit): array
    {
        $words = FullTextSearch::clean($words);
        $query = $this->matching($chosen);

        if (mb_strlen($words) >= self::WORDS_MIN) {
            $this->itemSearch->constrain($query, $words);
        }

        return [
            'total' => (clone $query)->count(),
            'items' => $query->with(['customFieldValues', 'customFieldMultiValues'])->orderBy('name')->orderBy('id')->limit($limit)->get(),
        ];
    }

    /**
     * The offered products with these ids, in this order.
     *
     * @param  list<int>  $ids
     * @return list<CatalogueItem>
     */
    public function byIds(array $ids): array
    {
        $items = $this->matching([])->whereKey($ids)->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id): ?CatalogueItem => $items->get($id), $ids)));
    }

    /**
     * The offered product a website names by its SKU, else by its whole name
     * when only one has it.
     */
    public function byName(string $name): ?CatalogueItem
    {
        $sku = CatalogueItem::normalizeSku($name);

        if ($sku === null) {
            return null;
        }

        $item = $this->matching([])->where('sku_normalized', $sku)->first();

        if ($item !== null) {
            return $item;
        }

        $named = $this->matching([])->where('name', trim($name))->limit(2)->get();

        return $named->count() === 1 ? $named->first() : null;
    }

    /**
     * @param  array<string, string>  $chosen
     * @return Builder<CatalogueItem>
     */
    private function matching(array $chosen): Builder
    {
        $query = CatalogueItem::query()->offered()->where('type', ItemType::Product);

        foreach (array_intersect_key($chosen, $this->fields()) as $key => $value) {
            $query->whereCustomField($key, FilterOperator::Equals, $value);
        }

        return $query;
    }

    /**
     * Options in the order of the field, texts sorted as people count
     * (`9 mm` before `10 mm`). Texts that differ only in capitals are one.
     *
     * @param  Builder<CatalogueItem>  $items
     * @return list<array{value: string, label: string}>
     */
    private function choicesOf(CustomField $field, Builder $items): array
    {
        $values = [];

        foreach ($this->customFieldQuery->texts($items, $field->key, self::CHOICES_MAX) as $value) {
            $values[mb_strtolower($value)] ??= $value;
        }

        if ($field->fieldType()->usesOptions()) {
            $values = array_values(array_intersect($field->optionValues(), $values));
        } else {
            sort($values, SORT_NATURAL | SORT_FLAG_CASE);
        }

        return array_map(fn (string $value): array => ['value' => $value, 'label' => $field->optionLabel($value) ?? $value], $values);
    }
}
