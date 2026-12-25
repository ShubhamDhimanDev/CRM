<?php

namespace App\Modules\Catalogue\Contracts\Concerns;

use App\Modules\Catalogue\Actions\PriceDocument;
use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentLineContent;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Catalogue\Models\CatalogueItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * For the requests that send the lines and discount of a quote or invoice.
 * The rules check only the shape; `PriceDocument` checks the values. A cost
 * price is refused from a user who may not see cost prices.
 *
 * @mixin FormRequest
 */
trait ReadsDocumentLines
{
    /**
     * @return array<string, list<mixed>>
     */
    private function documentLineRules(): array
    {
        return [
            'discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'discount_value' => ['nullable', 'string'],
            'lines' => ['present', 'array', 'list', 'max:'.PriceDocument::LINES_MAX],
            'lines.*' => ['array'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.catalogue_item_id' => ['nullable', 'integer'],
            'lines.*.sku' => ['nullable', 'string'],
            'lines.*.description' => ['nullable', 'string'],
            'lines.*.quantity' => ['nullable', 'string'],
            'lines.*.unit' => ['nullable', 'string'],
            'lines.*.unit_price' => ['nullable', 'string'],
            'lines.*.cost_price' => $this->mayEnterCost() ? ['nullable', 'string'] : ['prohibited'],
            'lines.*.tax_rate_key' => ['nullable', 'string'],
            'lines.*.discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'lines.*.discount_value' => ['nullable', 'string'],
        ];
    }

    /**
     * @return list<DocumentLineContent>
     */
    private function documentLines(): array
    {
        $lines = [];
        $entered = (array) $this->validated('lines');

        // Validated lines come in the order in which each first has a value for a rule.
        ksort($entered);

        foreach ($entered as $line) {
            $line = is_array($line) ? $line : [];

            $lines[] = new DocumentLineContent(
                description: $this->text($line, 'description') ?? '',
                quantity: $this->text($line, 'quantity') ?? '',
                unitPrice: $this->text($line, 'unit_price') ?? '',
                id: $this->id($line, 'id'),
                itemId: $this->id($line, 'catalogue_item_id'),
                sku: $this->text($line, 'sku'),
                unit: $this->text($line, 'unit'),
                taxRateKey: $this->text($line, 'tax_rate_key'),
                discount: $this->discount($line),
                includesCost: $this->mayEnterCost() && array_key_exists('cost_price', $line),
                costPrice: $this->text($line, 'cost_price'),
            );
        }

        return $lines;
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private function discount(array $values): ?DocumentDiscount
    {
        $type = DiscountType::tryFrom($this->text($values, 'discount_type') ?? '');

        return $type === null ? null : new DocumentDiscount($type, trim($this->text($values, 'discount_value') ?? ''));
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private function text(array $values, string $key): ?string
    {
        return is_string($value = $values[$key] ?? null) ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private function id(array $values, string $key): ?int
    {
        return is_numeric($value = $values[$key] ?? null) ? (int) $value : null;
    }

    private function mayEnterCost(): bool
    {
        return $this->user()?->can(CatalogueItem::VIEW_COST_PERMISSION) === true;
    }
}
