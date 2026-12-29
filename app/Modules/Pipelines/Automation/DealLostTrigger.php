<?php

namespace App\Modules\Pipelines\Automation;

use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Pipelines\Events\DealLost;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a deal is lost" (DES-0025, #36).
 */
class DealLostTrigger implements Trigger
{
    public const string KEY = 'pipelines.deal_lost';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('A deal is lost');
    }

    public function module(): string
    {
        return PipelinesModule::key();
    }

    public function event(): string
    {
        return DealLost::class;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof DealLost ? Deal::query()->find($event->dealId) : null;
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
