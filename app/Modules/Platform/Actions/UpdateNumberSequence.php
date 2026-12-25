<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\NumberSequenceRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\SequencePattern;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\ResetPeriod;
use App\Modules\Platform\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Sets how a kind of document is numbered (DES-0009 "Numbering", DES-0002
 * P6): the pattern, when the count starts again, and a higher next number,
 * for example to go on from another system. Creates the row when it does not
 * exist yet.
 *
 * The next number can only go up, because lower ones may be taken. The
 * change is audited by the model.
 */
class UpdateNumberSequence
{
    public const string PERMISSION = 'platform.commerce_settings.update';

    /**
     * High enough for any business, and low enough that a slip of the
     * keyboard cannot use up the counter.
     */
    public const int NEXT_NUMBER_MAX = 999_999_999_999;

    public function __construct(
        private readonly NumberSequenceRegistry $sequences,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  User|null  $actor  Null for system work such as a pack
     * @param  string  $key  A registered sequence
     * @param  int|null  $nextNumber  Null leaves the counter as it is
     *
     * @throws AuthorizationException when the actor may not edit the commerce settings
     * @throws InvalidArgumentException when no module registered the key
     * @throws ValidationException keyed `pattern`, `reset_period` or `next_number`
     */
    public function handle(?User $actor, string $key, string $pattern, ResetPeriod $resetPeriod, ?int $nextNumber = null): NumberSequence
    {
        if ($actor !== null) {
            Gate::forUser($actor)->authorize(self::PERMISSION);
        }

        $definition = $this->sequences->get($key);
        $pattern = trim($pattern);

        try {
            $fits = SequencePattern::of($pattern)->fits($resetPeriod);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['pattern' => $exception->getMessage()]);
        }

        if (! $fits) {
            throw ValidationException::withMessages(['pattern' => $resetPeriod === ResetPeriod::Monthly
                ? __('Add the year and the month to the pattern: the count starts again every month, so numbers would repeat.')
                : __('Add the year to the pattern: the count starts again every year, so numbers would repeat.')]);
        }

        return DB::transaction(function () use ($actor, $definition, $pattern, $resetPeriod, $nextNumber): NumberSequence {
            $sequence = NumberSequence::query()->where('key', $definition->key)->lockForUpdate()->first()
                ?? new NumberSequence(['key' => $definition->key, 'next_number' => 1, 'reset_period' => $resetPeriod]);
            $now = CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone);

            // Before comparing, so a number raised in a new period is not lost when the period starts.
            $sequence->enterPeriodOf($now);

            if ($nextNumber !== null) {
                $this->ensureCanRaise($sequence, $nextNumber);
                $sequence->next_number = $nextNumber;
            }

            if ($sequence->reset_period !== $resetPeriod) {
                $sequence->reset_period = $resetPeriod;
                // The count goes on in this period and starts again in the next one.
                $sequence->current_period = $resetPeriod->periodOf($now);
            }

            $sequence->pattern = $pattern;

            if ($sequence->isDirty(['pattern', 'reset_period', 'next_number']) || ! $sequence->exists) {
                $sequence->updated_by = $actor?->id;
                $sequence->save();
            }

            return $sequence;
        }, attempts: 3);
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanRaise(NumberSequence $sequence, int $nextNumber): void
    {
        if ($nextNumber < $sequence->next_number) {
            throw ValidationException::withMessages(['next_number' => __('The next number can only go up; it is :number now.', ['number' => $sequence->next_number])]);
        }

        if ($nextNumber > $sequence->next_number && $nextNumber > self::NEXT_NUMBER_MAX) {
            throw ValidationException::withMessages(['next_number' => __('The next number may be at most :max.', ['max' => self::NEXT_NUMBER_MAX])]);
        }
    }
}
