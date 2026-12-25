<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Data\PriceAdjustment;
use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What a bulk price change must fulfil, for its preview and its start.
 */
class PriceChangeRules
{
    use MoneyRules;

    public const int PERCENT_MAX = 1000;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  string  $value  Such as `5`, `-2.50` or `19.95`
     *
     * @throws ValidationException keyed `target` or `value`
     */
    public function adjustment(User $user, PriceTarget $target, PriceOperation $operation, string $value): PriceAdjustment
    {
        if ($target === PriceTarget::Cost && ! $user->can(CatalogueItem::VIEW_COST_PERMISSION)) {
            throw ValidationException::withMessages(['target' => __('You may not change cost prices.')]);
        }

        if ($this->settings->get(RegionalSettings::class)->currency === null) {
            throw ValidationException::withMessages(['value' => __('Set the currency in the regional settings before entering prices.')]);
        }

        $value = trim($value);

        Validator::make(['value' => $value], ['value' => ['bail', 'required', ...match ($operation) {
            PriceOperation::Percent => [$this->percentChange()],
            PriceOperation::Amount => [$this->amountChange(Currency::install())],
            PriceOperation::Set => $this->priceRules(),
        }]])->validate();

        return new PriceAdjustment($target, $operation, is_numeric($value) ? $value : '0');
    }

    /**
     * One change runs at a time, so a preview never shows prices that are
     * half changed.
     *
     * @throws ValidationException keyed `price_change`
     */
    public function ensureNoneIsRunning(?CataloguePriceChange $latest): void
    {
        if ($latest?->isOpen() === true) {
            throw ValidationException::withMessages(['price_change' => __('Another price change is still running. Wait until it is finished.')]);
        }
    }

    /**
     * Above -100, so that no percentage makes everything free by mistake.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function percentChange(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $percent = $this->plainDecimal($this->unsigned($value), 4);
            $limit = is_string($value) && str_starts_with($value, '-') ? '99.9999' : (string) self::PERCENT_MAX;

            if ($percent === null || $percent->compare(0) === 0 || $percent->compare($limit) > 0) {
                $fail(__('Enter a percentage such as 5 or -2.5, above -100 and at most :max.', ['max' => self::PERCENT_MAX]));
            }
        };
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function amountChange(Currency $currency): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($currency): void {
            $amount = $this->plainDecimal($this->unsigned($value), 15);

            if ($amount === null || $amount->compare(0) === 0 || $amount->round($currency->minorUnits())->compare($amount) !== 0) {
                $fail($currency->minorUnits() === 0
                    ? __('Enter a whole amount in :currency, such as 5 or -2.', ['currency' => $currency->code])
                    : __('Enter an amount in :currency such as 5 or -2.50, with at most :decimals decimal places.', ['currency' => $currency->code, 'decimals' => $currency->minorUnits()]));
            }
        };
    }

    private function unsigned(mixed $value): ?string
    {
        return is_string($value) ? (string) preg_replace('/^-/', '', $value) : null;
    }
}
