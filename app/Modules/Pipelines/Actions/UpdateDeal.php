<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Enums\DealPriority;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a deal's title, value and priority (DES-0007). Stage, pipeline,
 * owner and status change only through their own Actions. `RecordsAudit`
 * records the changed columns as `pipelines.deal.updated`; a save that
 * changes nothing records nothing. The caller authorises
 * `pipelines.deal.update` on the deal and saves custom fields and tags.
 */
class UpdateDeal
{
    public function __construct(private readonly DealRules $rules) {}

    /**
     * @throws ValidationException keyed `title` or `value`
     */
    public function handle(?User $actor, Deal $deal, string $title, ?string $value, DealPriority $priority): Deal
    {
        $title = $this->rules->title($title, '');
        $money = $this->rules->value($value);

        return DB::transaction(function () use ($deal, $title, $money, $priority): Deal {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);
            $deal->title = $title;
            $deal->priority = $priority;

            if ($money === null ? $deal->value !== null : ($deal->value === null || ! $deal->value->equals($money))) {
                $deal->value = $money;
            }

            $deal->save();

            return $deal;
        });
    }
}
