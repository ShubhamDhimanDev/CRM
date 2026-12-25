<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Enums\PriceChangeStatus;
use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Catalogue\Jobs\RunPriceChange;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use App\Modules\Catalogue\Queries\PriceChangeItems;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Has a worker change the prices of every item the list shows (DES-0009
 * "Catalogue", #38), or lets a change that stopped go on. The caller
 * authorises `catalogue.item.update`.
 *
 * A change starts from the preview the user saw: when another one was
 * started since, by a second click or by someone else, it is refused, so no
 * price goes up twice by accident.
 */
class ApplyPriceChange
{
    public function __construct(
        private readonly PriceChangeRules $rules,
        private readonly PriceChangeItems $items,
    ) {}

    /**
     * @param  array<array-key, mixed>  $filters  As the list's address has them
     * @param  int|null  $previousChangeId  The latest change when the preview was made
     *
     * @throws ValidationException keyed `filters…`, `target`, `value` or `price_change`
     */
    public function handle(User $user, array $filters, string $search, PriceTarget $target, PriceOperation $operation, string $value, ?int $previousChangeId): CataloguePriceChange
    {
        $adjustment = $this->rules->adjustment($user, $target, $operation, $value);
        $selection = $this->items->selection($user, $filters, $search);
        $count = $this->items->query($user, $selection, $adjustment)->count();

        if ($count === 0) {
            throw ValidationException::withMessages(['filters' => __('No item in the list has this price.')]);
        }

        return DB::transaction(function () use ($user, $adjustment, $selection, $count, $previousChangeId): CataloguePriceChange {
            $latest = CataloguePriceChange::query()->latest('id')->lockForUpdate()->first();
            $this->rules->ensureNoneIsRunning($latest);

            if ($latest?->id !== $previousChangeId) {
                throw ValidationException::withMessages(['price_change' => __('Prices were changed after this preview was made. Look at the new preview first.')]);
            }

            $change = CataloguePriceChange::query()->create([
                'filters' => $selection,
                'target' => $adjustment->target,
                'operation' => $adjustment->operation,
                'value' => $adjustment->value,
                'status' => PriceChangeStatus::Queued,
                'total_count' => $count,
                'started_by' => $user->id,
            ]);
            RunPriceChange::dispatch($change->id);

            return $change;
        }, attempts: 3);
    }

    /**
     * Goes on where the change stopped; no item is changed twice.
     *
     * @throws ValidationException keyed `price_change`
     */
    public function resume(CataloguePriceChange $change): CataloguePriceChange
    {
        return DB::transaction(function () use ($change): CataloguePriceChange {
            $latest = CataloguePriceChange::query()->latest('id')->lockForUpdate()->first();

            if ($latest?->id !== $change->id || ! $latest->canResume()) {
                throw ValidationException::withMessages(['price_change' => __('This price change cannot go on.')]);
            }

            $latest->fill(['status' => PriceChangeStatus::Queued, 'failure_reason' => null, 'finished_at' => null]);
            // Also when nothing changed: it is not idle any more.
            $latest->updated_at = now()->toImmutable();
            $latest->save();
            RunPriceChange::dispatch($latest->id);

            return $latest;
        }, attempts: 3);
    }
}
