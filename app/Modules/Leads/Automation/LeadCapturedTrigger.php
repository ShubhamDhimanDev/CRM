<?php

namespace App\Modules\Leads\Automation;

use App\Modules\Automation\Contracts\IgnoresEvents;
use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Events\LeadCaptured;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a new lead comes in" (DES-0008 "Triggers"); its subject
 * is the new deal. An enquiry added to an open deal and an imported lead do
 * not fire it: a file has up to 50,000 rows, often of old leads.
 */
class LeadCapturedTrigger implements IgnoresEvents, Trigger
{
    public function key(): string
    {
        return 'leads.lead_captured';
    }

    public function label(): string
    {
        return __('A new lead comes in');
    }

    public function module(): string
    {
        return LeadsModule::key();
    }

    public function event(): string
    {
        return LeadCaptured::class;
    }

    public function ignores(object $event): bool
    {
        return $event instanceof LeadCaptured && (! $event->isNewDeal || $event->isImported);
    }

    public function subject(object $event): ?Model
    {
        if (! $event instanceof LeadCaptured || ! $event->isNewDeal) {
            return null;
        }

        $submission = LeadSubmission::query()->with('source')->find($event->submissionId);

        return $submission === null || $submission->source->type === SourceType::Import
            ? null
            : Deal::query()->find($event->dealId);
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
