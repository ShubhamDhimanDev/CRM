<?php

namespace App\Modules\Pipelines\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the customer has no other deal that is open or was closed
 * later" (DES-0025): somebody who is talked to, or bought since, is not won
 * back, and of several lost deals only the last one counts.
 */
class CustomerHasNoLaterDeal implements Condition
{
    public function key(): string
    {
        return 'pipelines.customer_has_no_later_deal';
    }

    public function label(): string
    {
        return __('The customer has no other open or later deal');
    }

    public function module(): string
    {
        return PipelinesModule::key();
    }

    public function paramRules(): array
    {
        return [];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        return $subject instanceof Deal && ! Deal::query()
            ->where('contact_id', $subject->contact_id)
            ->whereKeyNot($subject->id)
            ->where(fn (Builder $deals): Builder => $deals
                ->where('status', DealStatus::Open)
                ->when($subject->closed_at !== null, fn (Builder $deals): Builder => $deals
                    ->orWhere('closed_at', '>', $subject->closed_at)
                    ->orWhere(fn (Builder $deals): Builder => $deals->where('closed_at', $subject->closed_at)->where('id', '>', $subject->id))))
            ->exists();
    }
}
