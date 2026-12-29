<?php

namespace App\Modules\Pipelines\Automation;

use App\Modules\Automation\Contracts\IgnoresEvents;
use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Pipelines\Events\DealCreated;
use App\Modules\Pipelines\Events\DealEnteredStage;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a deal enters a stage" (DES-0025, #54), also its first one,
 * won and lost. `DealIsInStage` says which. A deal from an imported file does
 * not fire it for the stage it arrives in: a file can have thousands of rows.
 */
class DealEnteredStageTrigger implements IgnoresEvents, Trigger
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

    public function ignores(object $event): bool
    {
        return $event instanceof DealCreated && $event->isImported;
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
