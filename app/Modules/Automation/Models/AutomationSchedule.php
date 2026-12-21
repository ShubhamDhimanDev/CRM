<?php

namespace App\Modules\Automation\Models;

use App\Modules\Automation\Database\Factories\AutomationScheduleFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The next occurrence of one recurring trigger (DES-0008 N8): engine
 * bookkeeping, written only by `automation:sweep` and when settings
 * change. It is also the subject of the steps its rules plan. Morph alias
 * `automation.schedule`.
 *
 * @property int $id
 * @property string $trigger
 * @property CarbonImmutable $next_run_at
 * @property CarbonImmutable|null $last_run_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['trigger', 'next_run_at', 'last_run_at'])]
#[UseFactory(AutomationScheduleFactory::class)]
class AutomationSchedule extends Model
{
    /** @use HasFactory<AutomationScheduleFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'next_run_at' => 'immutable_datetime',
            'last_run_at' => 'immutable_datetime',
        ];
    }
}
