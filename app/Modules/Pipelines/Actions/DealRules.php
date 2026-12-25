<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\Team;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The checks the deal Actions share (DES-0007 "Deal lifecycle", K19):
 * titles, values (a plain decimal of at least zero, needing the install
 * currency) and owners (active users) with their teams.
 */
class DealRules
{
    public const int TITLE_MAX = 255;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @throws ValidationException keyed `title`
     */
    public function title(string $title, string $fallback): string
    {
        $title = trim($title) === '' ? trim($fallback) : trim($title);

        if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
            throw ValidationException::withMessages(['title' => __('Enter a title of at most :max characters.', ['max' => self::TITLE_MAX])]);
        }

        return $title;
    }

    /**
     * The value to store, or null for none. Rounding to the currency's minor
     * units happens in the `AsMoney` cast.
     *
     * @throws ValidationException keyed `value`
     */
    public function value(?string $value): ?Money
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        try {
            $money = is_numeric($value) ? Money::of($value) : throw new InvalidArgumentException('Not a number.');
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['value' => __('Enter the value as a number such as 1250.50.')]);
        }

        if ($money->isNegative()) {
            throw ValidationException::withMessages(['value' => __('The value cannot be negative.')]);
        }

        $currency = $this->settings->get(RegionalSettings::class)->currency;

        if ($currency === null) {
            throw ValidationException::withMessages(['value' => __('Set the currency in the regional settings before entering values.')]);
        }

        if (! $money->rounded(Currency::of($currency))->isStorable()) {
            throw ValidationException::withMessages(['value' => __('The value is too large.')]);
        }

        return $money;
    }

    /**
     * The owner and team to store: an active owner, and the given team, else
     * the owner's primary team. No owner is the unassigned queue.
     *
     * @return array{owner_id: int|null, team_id: int|null}
     *
     * @throws ValidationException keyed `owner_id` or `team_id`
     */
    public function ownership(?User $owner, ?Team $team): array
    {
        if ($owner !== null && $owner->deactivated_at !== null) {
            throw ValidationException::withMessages(['owner_id' => __('Choose an active user.')]);
        }

        if ($team !== null && $team->archived_at !== null) {
            throw ValidationException::withMessages(['team_id' => __('Choose an active team.')]);
        }

        return ['owner_id' => $owner?->id, 'team_id' => $team->id ?? $owner?->primary_team_id];
    }
}
