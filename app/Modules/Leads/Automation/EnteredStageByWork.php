<?php

namespace App\Modules\Leads\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the deal is in its stage because of an enquiry or
 * somebody's work" (DES-0025). A file can bring thousands of old leads, and a
 * form that was never sent is no enquiry: both start nothing in the stage
 * they arrive in, only once somebody moves them.
 */
class EnteredStageByWork implements Condition
{
    public function key(): string
    {
        return 'leads.entered_stage_by_work';
    }

    public function label(): string
    {
        return __('The deal is not new from an imported file or an unfinished form');
    }

    public function module(): string
    {
        return LeadsModule::key();
    }

    public function paramRules(): array
    {
        return [];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        if (! $subject instanceof Deal) {
            return false;
        }

        if ($subject->stageChanges()->whereNotNull('from_stage_id')->exists()) {
            return true;
        }

        $attribution = LeadAttribution::query()->with('source')->where('deal_id', $subject->id)->first();

        return $attribution === null || (! $attribution->is_incomplete && $attribution->source->type !== SourceType::Import);
    }
}
