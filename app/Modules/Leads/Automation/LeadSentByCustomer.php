<?php

namespace App\Modules\Leads\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the customer sent the enquiry", through a form or an
 * ad platform: a lead that staff typed in needs no acknowledgement, nor does
 * a form the visitor did not send.
 */
class LeadSentByCustomer implements Condition
{
    public function key(): string
    {
        return 'leads.sent_by_customer';
    }

    public function label(): string
    {
        return __('The customer sent the enquiry online');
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

        $attribution = LeadAttribution::query()->with('source')->where('deal_id', $subject->id)->first();

        return $attribution !== null && ! $attribution->is_incomplete && in_array($attribution->source->type, [SourceType::Form, SourceType::AdPlatform, SourceType::Phone], true);
    }
}
