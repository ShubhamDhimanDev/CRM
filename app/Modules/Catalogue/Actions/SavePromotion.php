<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Data\PromotionData;
use App\Modules\Catalogue\Enums\PromotionKind;
use App\Modules\Catalogue\Enums\PromotionScope;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Adds a promotion or replaces its details (DES-0027, #40). Quotes that have
 * it keep the discount they were saved with. The caller authorises
 * `catalogue.promotion.update`.
 */
class SavePromotion
{
    use MoneyRules;

    public const int NAME_MAX = 100;

    public const int QUANTITY_MAX = 1000;

    public const int ITEMS_MAX = 500;

    public function __construct(
        private readonly Settings $settings,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  Promotion|null  $promotion  The one to change; null adds one
     *
     * @throws ValidationException keyed by column, or `item_ids`
     */
    public function handle(?User $actor, ?Promotion $promotion, PromotionData $data): Promotion
    {
        $attributes = $this->attributes($data);
        $itemIds = $data->scope === PromotionScope::Items && $data->kind !== PromotionKind::FirstOrder ? array_values(array_unique($data->itemIds)) : null;

        if ($itemIds !== null) {
            $this->checkItems($itemIds);
        }

        return DB::transaction(function () use ($actor, $promotion, $attributes, $itemIds): Promotion {
            $promotion = $promotion === null
                ? new Promotion(['created_by' => $actor?->id])
                : Promotion::query()->lockForUpdate()->findOrFail($promotion->id);

            $promotion->fill($attributes);

            if ($promotion->isDirty()) {
                $promotion->updated_by = $actor?->id;
                $promotion->save();
            }

            $before = $promotion->items()->orderBy('catalogue_items.id')->pluck('catalogue_items.id')->all();
            $changes = $promotion->items()->sync($itemIds ?? []);

            if (array_filter($changes) !== []) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'catalogue.promotion.items_changed',
                    subject: $promotion,
                    before: ['item_ids' => $before],
                    after: ['item_ids' => $itemIds ?? []],
                ));
            }

            return $promotion;
        });
    }

    /**
     * The columns to store; those of the other kinds are emptied.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function attributes(PromotionData $data): array
    {
        $currency = $this->settings->get(RegionalSettings::class)->currency;
        $only = fn (PromotionKind $kind, ?string $value): ?string => $data->kind === $kind && trim((string) $value) !== '' ? trim((string) $value) : null;
        $attributes = [
            'name' => trim($data->name),
            'kind' => $data->kind,
            'buy_quantity' => $only(PromotionKind::BuyPay, $data->buyQuantity),
            'pay_quantity' => $only(PromotionKind::BuyPay, $data->payQuantity),
            'amount_off' => $only(PromotionKind::AmountOff, $data->amountOff),
            'percent' => $only(PromotionKind::FirstOrder, $data->percent),
            // A first-order promotion is for the whole quote.
            'scope' => $data->kind === PromotionKind::FirstOrder ? PromotionScope::All : $data->scope,
            'starts_on' => $data->startsOn,
            'ends_on' => $data->endsOn,
            'is_active' => $data->isActive,
        ];
        $required = fn (PromotionKind $kind): string => $data->kind === $kind ? 'required' : 'nullable';

        Validator::make($attributes, [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX],
            'buy_quantity' => [$required(PromotionKind::BuyPay), 'bail', 'integer', 'min:2', 'max:'.self::QUANTITY_MAX],
            'pay_quantity' => [$required(PromotionKind::BuyPay), 'bail', 'integer', 'min:1', function (string $attribute, mixed $value, Closure $fail) use ($attributes): void {
                if ((int) $value >= (int) $attributes['buy_quantity']) {
                    $fail(__('The customer must pay for fewer than they buy.'));
                }
            }],
            'amount_off' => [$required(PromotionKind::AmountOff), ...($currency === null ? [] : $this->amountRules(Currency::of($currency))), $this->aboveZero(), function (string $attribute, mixed $value, Closure $fail) use ($currency): void {
                if ($currency === null) {
                    $fail(__('Set the currency in the regional settings before entering prices.'));
                }
            }],
            'percent' => [$required(PromotionKind::FirstOrder), ...$this->percentRules(), $this->aboveZero()],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], attributes: [
            'buy_quantity' => __('quantity to buy'),
            'pay_quantity' => __('quantity to pay for'),
            'amount_off' => __('amount'),
            'percent' => __('percentage'),
            'starts_on' => __('first day'),
            'ends_on' => __('last day'),
        ])->validate();

        return $attributes;
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function aboveZero(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_numeric($value) && (float) $value <= 0) {
                $fail(__('Enter a number above zero.'));
            }
        };
    }

    /**
     * @param  list<int>  $itemIds
     *
     * @throws ValidationException keyed `item_ids`
     */
    private function checkItems(array $itemIds): void
    {
        $error = match (true) {
            $itemIds === [] => __('Choose at least one item.'),
            count($itemIds) > self::ITEMS_MAX => __('Choose at most :max items.', ['max' => self::ITEMS_MAX]),
            CatalogueItem::query()->whereKey($itemIds)->count() !== count($itemIds) => __('One of the chosen items is not in the catalogue.'),
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['item_ids' => $error]);
        }
    }
}
