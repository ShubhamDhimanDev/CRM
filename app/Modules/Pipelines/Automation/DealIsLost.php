<?php

namespace App\Modules\Pipelines\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the deal is still lost" (DES-0025), without having been
 * opened again since the rule started.
 */
class DealIsLost implements Condition
{
    public function key(): string
    {
        return 'pipelines.deal_is_lost';
    }

    public function label(): string
    {
        return __('The deal is still lost');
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
        $since = $context['occurred_at'] ?? null;

        return $subject instanceof Deal
            && ! $subject->trashed()
            && $subject->status === DealStatus::Lost
            && (! is_string($since) || $subject->lost_at?->lessThanOrEqualTo(CarbonImmutable::parse($since)) === true);
    }
}
