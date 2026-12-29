<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Enums\StockMovementKind;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Data\Decimal;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Changes the quantity on hand of a product by hand (DES-0027, #39): counted
 * again, received or taken out. The first count starts counting its stock,
 * and `stop()` ends that. The caller authorises `catalogue.stock.update`.
 */
class ChangeStock
{
    use MoneyRules;

    public const int NOTE_MAX = 255;

    public function __construct(private readonly RecordStockMovement $recordStockMovement) {}

    /**
     * @param  string  $quantity  The new quantity on hand for a count, else what was added or taken
     * @param  bool  $setsLowAt  False leaves the warning level as it is
     *
     * @throws ValidationException keyed `kind`, `quantity`, `note`, `low_at` or `stock`
     */
    public function handle(?User $actor, CatalogueItem $item, StockMovementKind $kind, string $quantity, ?string $note = null, bool $setsLowAt = false, ?string $lowAt = null): CatalogueItem
    {
        $values = ['kind' => $kind->value, 'quantity' => trim($quantity), 'note' => $this->text($note), 'low_at' => $setsLowAt ? $this->text($lowAt) : null];

        Validator::make($values, [
            'kind' => ['in:'.implode(',', array_column(StockMovementKind::byHand(), 'value'))],
            'quantity' => ['required', ...($kind === StockMovementKind::Count ? [$this->countRule()] : $this->quantityRules())],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
            'low_at' => ['nullable', $this->countRule()],
        ])->validate();

        return DB::transaction(function () use ($actor, $item, $kind, $values, $setsLowAt): CatalogueItem {
            $item = CatalogueItem::query()->lockForUpdate()->findOrFail($item->id);
            $entered = new Decimal($this->number($values['quantity']));

            if ($item->type !== ItemType::Product) {
                throw ValidationException::withMessages(['stock' => __('Only products have a stock.')]);
            }

            if ($item->stock_quantity === null && $kind !== StockMovementKind::Count) {
                throw ValidationException::withMessages(['stock' => __('The stock of this item is not counted yet. Enter how many there are first.')]);
            }

            $onHand = new Decimal($item->stock_quantity ?? '0');
            $change = match ($kind) {
                StockMovementKind::Count => $entered->sub($onHand),
                StockMovementKind::Removed => (new Decimal('0'))->sub($entered),
                default => $entered,
            };

            if ($kind === StockMovementKind::Removed && $entered->compare($onHand) > 0) {
                throw ValidationException::withMessages(['quantity' => __('There are not that many on hand.')]);
            }

            if ($setsLowAt) {
                $item->stock_low_at = $values['low_at'] === null ? null : $this->number($values['low_at']);
            }

            $item->updated_by = $actor?->id;
            $this->recordStockMovement->handle($item, $kind, $change, $values['note'], $actor?->id);

            return $item;
        });
    }

    /**
     * Forgets the quantity on hand; what happened to it stays on record.
     */
    public function stop(?User $actor, CatalogueItem $item): CatalogueItem
    {
        return DB::transaction(function () use ($actor, $item): CatalogueItem {
            $item = CatalogueItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($item->stock_quantity !== null) {
                $item->fill(['stock_quantity' => null, 'stock_low_at' => null, 'updated_by' => $actor?->id])->save();
            }

            return $item;
        });
    }

    /**
     * Zero or more, as `quantityRules()` without its lower limit.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function countRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->plainDecimal($value, 11) === null) {
                $fail(__('Enter a quantity of zero or more, with at most four decimal places.'));
            }
        };
    }

    private function text(?string $text): ?string
    {
        return trim((string) $text) === '' ? null : trim((string) $text);
    }

    /**
     * @return numeric-string
     */
    private function number(string $value): string
    {
        return is_numeric($value) ? $value : '0';
    }
}
