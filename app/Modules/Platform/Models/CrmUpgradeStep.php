<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Database\Factories\CrmUpgradeStepFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An upgrade step that has run (DES-0006 "crm:upgrade"), keyed
 * `<module-key>.<version>.<slug>`. A fresh install marks every registered
 * step as ran.
 *
 * @property int $id
 * @property string $step
 * @property string $version
 * @property CarbonImmutable $ran_at
 */
#[Fillable(['step', 'version', 'ran_at'])]
#[UseFactory(CrmUpgradeStepFactory::class)]
class CrmUpgradeStep extends Model
{
    /** @use HasFactory<CrmUpgradeStepFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ran_at' => 'immutable_datetime',
        ];
    }
}
