<?php

namespace App\Modules\Pipelines\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the deal is in this stage" (DES-0025), without having left
 * it since the rule started: a deal that comes back starts anew.
 */
class DealIsInStage implements Condition
{
    public function key(): string
    {
        return 'pipelines.deal_is_in_stage';
    }

    public function label(): string
    {
        return __('The deal is still in the stage');
    }

    public function module(): string
    {
        return PipelinesModule::key();
    }

    public function paramRules(): array
    {
        return ['stage_id' => ['required', 'integer']];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        $since = $context['occurred_at'] ?? null;

        return $subject instanceof Deal
            && ! $subject->trashed()
            && $subject->stage_id === $params['stage_id']
            && (! is_string($since) || $subject->stage_entered_at->lessThanOrEqualTo(CarbonImmutable::parse($since)));
    }
}
