<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Contracts\DealDeletionGuards;
use App\Modules\Pipelines\Events\DealDeleted;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Soft-deletes a deal (DES-0007, amended by DES-0011) unless a registered
 * `DealDeletionGuard` refuses (Billing, while an invoice is issued); the
 * refusal is a validation error keyed `deal`. `RecordsAudit` records
 * `pipelines.deal.deleted` and `DealDeleted` is dispatched after commit
 * (Scheduling and Quotes listen). The caller authorises
 * `pipelines.deal.delete` on the deal.
 */
class DeleteDeal
{
    public function __construct(private readonly DealDeletionGuards $guards) {}

    /**
     * @throws ValidationException keyed `deal`
     */
    public function handle(?User $actor, Deal $deal): void
    {
        DB::transaction(function () use ($deal): void {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);

            foreach ($this->guards->all() as $guard) {
                $refusal = $guard->refusal($deal);

                if ($refusal !== null) {
                    throw ValidationException::withMessages(['deal' => $refusal]);
                }
            }

            $deal->delete();

            DB::afterCommit(fn () => DealDeleted::dispatch($deal->id));
        });
    }
}
