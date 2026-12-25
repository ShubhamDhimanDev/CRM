<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Database\Factories\NumberSequenceFactory;
use App\Modules\Platform\Enums\ResetPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The counter of one kind of document number (DES-0009 "Numbering", DES-0002
 * P6). Morph alias `platform.number_sequence`.
 *
 * `current_period` is the year or month the counter is in, such as `2026` or
 * `2026-12`; a new period starts at 1 again. The numbering service moves the
 * counter without model events, so only changes by an admin are audited.
 *
 * @property int $id
 * @property string $key
 * @property string $pattern
 * @property int $next_number
 * @property ResetPeriod $reset_period
 * @property string|null $current_period
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $updater
 */
#[Fillable(['key', 'pattern', 'next_number', 'reset_period', 'current_period', 'updated_by'])]
#[UseFactory(NumberSequenceFactory::class)]
class NumberSequence extends Model
{
    /** @use HasFactory<NumberSequenceFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'platform.number_sequence';

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Starts at 1 again when the date is in a later period than the counter.
     * An earlier one, after a change of the timezone, keeps the counter:
     * going back would give out the same numbers twice.
     *
     * @param  CarbonImmutable  $date  In the install timezone
     */
    public function enterPeriodOf(CarbonImmutable $date): void
    {
        $period = $this->reset_period->periodOf($date);

        if ($period === null || ($this->current_period !== null && $period <= $this->current_period)) {
            return;
        }

        if ($this->current_period !== null) {
            $this->next_number = 1;
        }

        $this->current_period = $period;
    }

    /**
     * The date to write in a number: the given one, or the first day of the
     * counter's period when that is later.
     *
     * @param  CarbonImmutable  $date  In the install timezone
     */
    public function dateInPeriod(CarbonImmutable $date): CarbonImmutable
    {
        $period = $this->reset_period->periodOf($date);

        if ($period === null || $this->current_period === null || $period >= $this->current_period) {
            return $date;
        }

        return CarbonImmutable::parse(strlen($this->current_period) === 4 ? "{$this->current_period}-01-01" : "{$this->current_period}-01", $date->getTimezone());
    }

    public function auditLabel(): ?string
    {
        return $this->key;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'next_number' => 'integer',
            'reset_period' => ResetPeriod::class,
            'updated_by' => 'integer',
        ];
    }
}
