<?php

namespace App\Modules\Pipelines\Automation;

use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Pipelines\Events\DealEnteredStage;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a deal enters a stage" (DES-0025, #54), also its first one,
 * won and lost. `DealIsInStage` says which.
 */
class DealEnteredStageTrigger implements Trigger
{
    public const string KEY = 'pipelines.deal_entered_stage';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('A deal enters a stage');
    }

    public function module(): string
    {
        return PipelinesModule::key();
    }

    public function event(): string
    {
        return DealEnteredStage::class;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof DealEnteredStage ? Deal::query()->find($event->dealId()) : null;
    }

    public function anchors(): array
    {
        return [];
    }

    public function anchorLabel(string $anchor): string
    {
        return $anchor;
    }

    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable
    {
        return null;
    }
}
