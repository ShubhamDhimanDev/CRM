<?php

namespace App\Modules\Pipelines\Automation;

use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Automation\Contracts\Condition;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the deal is still open" (DES-0008 "Conditions"), also
 * for a part of a deal, such as its quote.
 */
class DealIsOpen implements Condition
{
    public function __construct(private readonly TimelineTargetRegistry $targets) {}

    public function key(): string
    {
        return 'pipelines.deal_is_open';
    }

    public function label(): string
    {
        return __('The deal is still open');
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
        $deal = $this->targets->recordOf($subject);

        return $deal instanceof Deal && ! $deal->trashed() && $deal->status === DealStatus::Open;
    }
}
