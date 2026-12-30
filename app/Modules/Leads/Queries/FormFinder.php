<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Queries\ProductFinder;
use App\Modules\Leads\Actions\RecordLeadProducts;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Models\CustomField;

/**
 * The product finder above a website form (DES-0032, #3): what visitors
 * choose by, what they find, and what they looked for.
 *
 * Everything it shows is public. That is the name of a product, the details
 * chosen by and, when the form says so, the sell price; never the SKU, the
 * cost price or how many there are. Without the Catalogue module there is no
 * finder, and the form works as any other.
 */
class FormFinder
{
    public const int RESULTS_MAX = 12;

    private const int VALUE_MAX = 255;

    /** The module with the products; optional, so asked for first. */
    private const string CATALOGUE = 'catalogue';

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly ProductFinder $productFinder,
        private readonly CustomFields $customFields,
        private readonly Settings $settings,
        private readonly MoneyFormatter $money,
    ) {}

    public function isAvailable(): bool
    {
        return $this->modules->isEnabled(self::CATALOGUE);
    }

    /**
     * Whether a posted field comes from the finder, not from the form.
     */
    public static function isOwnField(string $name): bool
    {
        return in_array($name, [FormOptions::PRODUCTS_FIELD, FormOptions::WORDS_FIELD], true)
            || str_starts_with($name, FormOptions::SEARCH_FIELD.'.');
    }

    /**
     * The details an administrator can let visitors choose by.
     *
     * @param  list<string>  $current  Keys in use, which stay in the list when their field is archived
     * @return list<array{value: string, label: string}>
     */
    public function fieldOptions(array $current = []): array
    {
        $options = [];

        if ($this->isAvailable()) {
            foreach ($this->productFinder->fields() as $field) {
                $options[] = ['value' => $field->key, 'label' => $field->label];
            }
        }

        foreach (array_diff($current, array_column($options, 'value')) as $key) {
            $label = $this->customFields->field(CatalogueItem::ALIAS, $key)->label ?? $key;
            $options[] = ['value' => $key, 'label' => $this->isAvailable() ? __(':field (archived)', ['field' => $label]) : $label];
        }

        return $options;
    }

    /**
     * What the embed script needs to draw the finder; null for a form
     * without one.
     *
     * @return array{url: string, names: array{products: string, search: string, words: string}, minWords: int, maxProducts: int, fields: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>, texts: array<string, string>}|null
     */
    public function embedded(LeadSource $source, FormOptions $options): ?array
    {
        if (! $options->hasFinder || ! $this->isAvailable()) {
            return null;
        }

        $fields = $this->fieldsOf($options);
        $choices = $this->productFinder->choices(array_keys($fields));

        return [
            'url' => route('leads.capture.products', ['publicKey' => $source->public_key]),
            'names' => ['products' => FormOptions::PRODUCTS_FIELD, 'search' => FormOptions::SEARCH_FIELD, 'words' => FormOptions::WORDS_FIELD],
            'minWords' => ProductFinder::WORDS_MIN,
            'maxProducts' => RecordLeadProducts::PRODUCTS_MAX,
            'fields' => array_values(array_map(
                fn (CustomField $field): array => ['key' => $field->key, 'label' => $field->label, 'options' => $choices[$field->key] ?? []],
                $fields,
            )),
            'texts' => [
                'title' => __('Find your product'),
                'words' => __('Search by name'),
                'any' => __('Any'),
                'choose' => __('Choose'),
                'chosen' => __('Chosen'),
                'chosenList' => __('You chose:'),
                'remove' => __('Remove'),
                'one' => __('1 product found'),
                'many' => __(':count products found'),
                'more' => __(':count products found. These are the first ones; choose more details to see fewer.'),
                'none' => __('Nothing found. Send us the form and we will look for you.'),
                'error' => __('The search does not work right now. Send us the form and we will look for you.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $input  The cleaned query of the address, with the same names as in a form post
     * @return array{total: int, products: list<array{id: int, name: string, details: string, price: string|null}>, choices: array<string, list<array{value: string, label: string}>>|object}
     */
    public function find(FormOptions $options, array $input): array
    {
        $fields = $this->fieldsOf($options);
        $chosen = $this->chosen($fields, $input);
        $found = $this->productFinder->find($chosen, $this->words($input), self::RESULTS_MAX);
        $products = [];
        // Amounts cannot be written before the install has a currency.
        $showsPrices = $options->finderShowsPrices && $this->settings->get(RegionalSettings::class)->currency !== null;

        foreach ($found['items'] as $item) {
            $products[] = [
                'id' => $item->id,
                'name' => $item->name,
                'details' => $this->details($item, $fields),
                'price' => $showsPrices ? $this->price($item) : null,
            ];
        }

        $choices = $this->productFinder->choices(array_keys($fields), $chosen);

        return ['total' => $found['total'], 'products' => $products, 'choices' => $choices === [] ? (object) [] : $choices];
    }

    /**
     * What a visitor looked for and chose, from the fields of their form.
     * Empty for a form without a finder: anybody can post these names.
     *
     * @param  array<string, mixed>  $payload
     * @return array{fields: array<string, string>, text: string|null, productIds: list<int>}
     */
    public function searched(LeadSource $source, array $payload): array
    {
        $options = FormOptions::of($source);

        if (! $options->hasFinder || ! $this->isAvailable()) {
            return ['fields' => [], 'text' => null, 'productIds' => []];
        }

        $fields = $this->fieldsOf($options);
        $chosen = $this->chosen($fields, $payload);
        $words = $this->words($payload);
        $parts = [];

        foreach ($chosen as $key => $value) {
            $parts[] = $fields[$key]->label.': '.($fields[$key]->optionLabel($value) ?? $value);
        }

        if ($words !== '') {
            $parts[] = $words;
        }

        $ids = $payload[FormOptions::PRODUCTS_FIELD] ?? [];
        $ids = array_filter(is_array($ids) ? $ids : [$ids], fn (mixed $id): bool => is_int($id) || (is_string($id) && preg_match('/^\d{1,18}$/D', $id) === 1));

        return [
            'fields' => $chosen,
            'text' => $parts === [] ? null : implode(', ', $parts),
            'productIds' => array_values(array_unique(array_map(intval(...), $ids))),
        ];
    }

    /**
     * The fields of the form's finder that still exist, in its order.
     *
     * @return array<string, CustomField>
     */
    private function fieldsOf(FormOptions $options): array
    {
        $fields = $this->productFinder->fields();
        $used = [];

        foreach ($options->finderFields as $key) {
            if (isset($fields[$key])) {
                $used[$key] = $fields[$key];
            }
        }

        return $used;
    }

    /**
     * @param  array<string, CustomField>  $fields
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function chosen(array $fields, array $input): array
    {
        $chosen = [];

        foreach (array_keys($fields) as $key) {
            $value = $input[FormOptions::SEARCH_FIELD.'.'.$key] ?? null;
            $value = is_scalar($value) ? trim((string) $value) : '';

            if ($value !== '' && mb_strlen($value) <= self::VALUE_MAX) {
                $chosen[$key] = $value;
            }
        }

        return $chosen;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function words(array $input): string
    {
        $words = $input[FormOptions::WORDS_FIELD] ?? null;

        return is_scalar($words) ? mb_substr(trim((string) $words), 0, self::VALUE_MAX) : '';
    }

    /**
     * @param  array<string, CustomField>  $fields
     */
    private function details(CatalogueItem $item, array $fields): string
    {
        $values = $item->customFields();
        $regional = $this->settings->get(RegionalSettings::class);
        $texts = array_map(fn (CustomField $field): string => $field->fieldType()->format($values[$field->key] ?? null, $field, $regional), array_values($fields));

        return implode(' · ', array_filter($texts, fn (string $text): bool => $text !== ''));
    }

    private function price(CatalogueItem $item): string
    {
        $tax = $this->settings->get(TaxSettings::class);
        $price = $this->money->format($item->sell_price);

        return $tax->prices_include_tax ? $price : __(':price + :tax', ['price' => $price, 'tax' => $tax->tax_label]);
    }
}
