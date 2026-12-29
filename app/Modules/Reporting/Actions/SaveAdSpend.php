<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Reporting\Data\AdSpendData;
use App\Modules\Reporting\Models\AdSpend;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Adds ad spend or changes it (DES-0024 "Ad spend", #62). The spend of a
 * campaign, or of a channel without one, cannot be entered twice for the
 * same day. Audited through `RecordsAudit`. The caller authorises
 * `reporting.ad_spend.update`.
 */
class SaveAdSpend
{
    use MoneyRules;

    public const int CAMPAIGN_MAX = 255;

    public const int NOTE_MAX = 500;

    public const int DAYS_MAX = 366;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  AdSpend|null  $spend  The spend to change; null adds one
     *
     * @throws ValidationException keyed by column
     */
    public function handle(?User $actor, AdSpendData $data, ?AdSpend $spend = null): AdSpend
    {
        try {
            return DB::transaction(function () use ($actor, $data, $spend): AdSpend {
                $spend = $spend === null ? new AdSpend(['created_by' => $actor?->id]) : AdSpend::query()->lockForUpdate()->findOrFail($spend->id);
                $spend->fill($this->attributes($data, $spend));

                if ($spend->isDirty()) {
                    $spend->updated_by = $actor?->id;
                    $spend->save();
                }

                return $spend;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['first_day' => __('Somebody else just entered this spend.')]);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function attributes(AdSpendData $data, AdSpend $spend): array
    {
        $optional = fn (?string $text): ?string => trim((string) $text) === '' ? null : trim((string) $text);
        $attributes = [
            'first_day' => $data->firstDay,
            'last_day' => $data->lastDay,
            'channel' => $data->channel,
            'campaign' => $optional($data->campaign),
            'amount' => trim($data->amount),
            'note' => $optional($data->note),
        ];
        $currency = $this->settings->get(RegionalSettings::class)->currency;

        if ($currency === null) {
            throw ValidationException::withMessages(['amount' => __('Set the currency in the regional settings before entering amounts.')]);
        }

        $day = ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'];

        Validator::make($attributes, [
            'first_day' => $day,
            'last_day' => [...$day, 'after_or_equal:first_day', $this->notTooLong($attributes['first_day'])],
            'channel' => ['required', 'string', $this->offeredChannel($spend)],
            'campaign' => ['nullable', 'string', 'max:'.self::CAMPAIGN_MAX],
            'amount' => ['required', ...$this->amountRules(Currency::of($currency))],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
        ], ['last_day.after_or_equal' => __('The last day cannot be before the first.')])->validate();

        $this->guardOverlap($attributes, $spend);

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException keyed `first_day`
     */
    private function guardOverlap(array $attributes, AdSpend $spend): void
    {
        $other = AdSpend::query()
            ->where('channel', $attributes['channel'])
            ->where('campaign_key', AdSpend::campaignKey($attributes['campaign']))
            ->where('first_day', '<=', $attributes['last_day'])
            ->where('last_day', '>=', $attributes['first_day'])
            ->when($spend->exists, fn ($query) => $query->whereKeyNot($spend->id))
            ->orderBy('first_day')
            ->first();

        if ($other !== null) {
            throw ValidationException::withMessages(['first_day' => $attributes['campaign'] === null
                ? __('Spend of this channel without a campaign is already entered for :from to :to.', ['from' => $other->first_day, 'to' => $other->last_day])
                : __('Spend of this campaign is already entered for :from to :to.', ['from' => $other->first_day, 'to' => $other->last_day])]);
        }
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function notTooLong(string $firstDay): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($firstDay): void {
            $first = strtotime($firstDay.' UTC');
            $last = is_string($value) ? strtotime($value.' UTC') : false;

            if ($first !== false && $last !== false && ($last - $first) / 86_400 >= self::DAYS_MAX) {
                $fail(__('Enter at most one year at a time.'));
            }
        };
    }

    /**
     * Spend may keep a channel that was removed after it was chosen.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function offeredChannel(AdSpend $spend): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($spend): void {
            if ($value !== $spend->getOriginal('channel') && ! $this->settings->get(LeadChannelsSettings::class)->has((string) $value)) {
                $fail(__('Choose a channel from the list.'));
            }
        };
    }
}
