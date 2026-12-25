<?php

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentInput;
use App\Modules\Catalogue\Data\DocumentLineContent;
use App\Modules\Catalogue\Data\DocumentLineInput;
use App\Modules\Catalogue\Data\DocumentTaxRate;
use App\Modules\Catalogue\Data\KeptDocumentLine;
use App\Modules\Catalogue\Data\PricedDocument;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\TaxRounding;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Checks the lines of a quote or invoice and works out the totals with the
 * document's own tax setup (DES-0009 M7, T2). Saving stores the result and a
 * preview only shows it, so both always give the same totals. It writes
 * nothing.
 */
class PriceDocument
{
    use MoneyRules;

    public const int LINES_MAX = 200;

    public const int DESCRIPTION_MAX = 2000;

    public const int SKU_MAX = 64;

    public const int UNIT_MAX = 20;

    public function __construct(
        private readonly CalculateTotals $calculateTotals,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  list<DocumentLineContent>  $lines
     * @param  array<int, KeptDocumentLine>  $kept  The stored lines of the document by id
     * @param  bool  $isPreview  While someone types: a line may still lack its description
     *
     * @throws ValidationException keyed `lines.<index>.<column>`, `lines` or `discount_value`
     */
    public function handle(
        array $lines,
        array $kept,
        bool $pricesIncludeTax,
        TaxRounding $rounding,
        Currency $currency,
        ?DocumentDiscount $discount = null,
        bool $isPreview = false,
    ): PricedDocument {
        if (count($lines) > self::LINES_MAX) {
            throw ValidationException::withMessages(['lines' => __('There can be at most :max lines.', ['max' => self::LINES_MAX])]);
        }

        $items = CatalogueItem::query()->whereKey(array_values(array_filter(array_map(fn (DocumentLineContent $line): ?int => $line->itemId, $lines))))->get()->keyBy('id');

        $columns = [];
        $inputs = [];
        $errors = [];

        foreach ($lines as $index => $line) {
            $before = $line->id === null ? null : ($kept[$line->id] ?? null);
            $item = $line->itemId === null ? null : $items->get($line->itemId);

            $columns[] = $this->columns($line, $before, $item);
            $errors += $this->errors($index, $line, $columns[$index], $before, $item, $isPreview);

            $taxRate = $this->taxRate($line, $before, $item);

            if ($taxRate === null) {
                $errors["lines.{$index}.tax_rate_key"] = [__('Choose a tax rate from the list.')];
                $taxRate = new DocumentTaxRate('', '', '0');
            }

            $columns[$index] += ['tax_rate_key' => $taxRate->key, 'tax_name' => $taxRate->name, 'tax_percent' => $taxRate->percent];
            $inputs[] = new DocumentLineInput($columns[$index]['quantity'], $columns[$index]['unit_price'], $taxRate, $line->discount);
        }

        $totals = null;

        try {
            $totals = $this->calculateTotals->handle(new DocumentInput($inputs, $pricesIncludeTax, $rounding, $currency, $discount));
        } catch (ValidationException $exception) {
            // Shown together with the other mistakes, not after them.
            $errors += $exception->errors();
        }

        if ($errors !== [] || $totals === null) {
            throw ValidationException::withMessages($errors);
        }

        $priced = [];

        foreach ($columns as $index => $values) {
            $amounts = $totals->lines[$index];
            $priced[] = ['id' => $lines[$index]->id, 'columns' => [
                ...$values,
                'position' => $index,
                'subtotal' => $amounts->subtotal,
                'discount' => $amounts->discount,
                'document_discount_share' => $amounts->documentDiscountShare,
                'net' => $amounts->net,
                'tax' => $amounts->tax,
                'total' => $amounts->total,
            ]];
        }

        return new PricedDocument($priced, $totals);
    }

    /**
     * What is stored of the line, trimmed, without its tax rate and amounts.
     *
     * @return array{catalogue_item_id: int|null, sku: string|null, description: string, quantity: string, unit: string|null, unit_price: string, cost_price: string|null, discount_type: string|null, discount_value: string|null}
     */
    private function columns(DocumentLineContent $line, ?KeptDocumentLine $before, ?CatalogueItem $item): array
    {
        $optional = fn (?string $text): ?string => trim((string) $text) === '' ? null : trim((string) $text);
        $cost = match (true) {
            $line->includesCost => $optional($line->costPrice),
            $before !== null && $before->itemId === $line->itemId => $before->costPrice?->storageValue(),
            default => $item?->cost_price?->storageValue(),
        };

        return [
            'catalogue_item_id' => $line->itemId,
            'sku' => $optional($line->sku),
            'description' => trim($line->description),
            'quantity' => trim($line->quantity),
            'unit' => $optional($line->unit),
            'unit_price' => trim($line->unitPrice),
            'cost_price' => $cost,
            'discount_type' => $line->discount?->type->value,
            'discount_value' => $line->discount?->value,
        ];
    }

    /**
     * What the calculator does not check. A line keeps its item after that
     * was archived or switched off; a new line cannot take it.
     *
     * @param  array<string, mixed>  $columns
     * @return array<string, list<string>>
     */
    private function errors(int $index, DocumentLineContent $line, array $columns, ?KeptDocumentLine $before, ?CatalogueItem $item, bool $isPreview): array
    {
        $validator = Validator::make($columns, [
            'description' => $isPreview ? [] : ['required', 'string', 'max:'.self::DESCRIPTION_MAX],
            'sku' => ['nullable', 'string', 'max:'.self::SKU_MAX],
            'unit' => ['nullable', 'string', 'max:'.self::UNIT_MAX],
            'cost_price' => ['nullable', ...$this->priceRules()],
        ]);
        $errors = [];

        foreach ($validator->errors()->getMessages() as $column => $messages) {
            $errors["lines.{$index}.{$column}"] = array_values($messages);
        }

        $isKept = $before !== null && $before->itemId === $line->itemId;

        if ($line->itemId !== null && ! $isKept && ($item === null || $item->isArchived() || ! $item->is_active)) {
            $errors["lines.{$index}.catalogue_item_id"] = [__('This item is no longer offered in the catalogue.')];
        }

        return $errors;
    }

    /**
     * The rate with its name of today, or null when it cannot be chosen. A
     * line keeps its rate after that was archived.
     */
    private function taxRate(DocumentLineContent $line, ?KeptDocumentLine $before, ?CatalogueItem $item): ?DocumentTaxRate
    {
        $tax = $this->settings->get(TaxSettings::class);
        $key = $line->taxRateKey ?? $item->tax_rate_key ?? $tax->default_rate_key;
        $rate = $tax->rate($key);

        if ($rate === null || ($rate['archived'] && $before?->taxRateKey !== $key)) {
            return null;
        }

        return new DocumentTaxRate($rate['key'], $rate['name'], $rate['percent']);
    }
}
