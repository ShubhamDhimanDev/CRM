<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\SaveAutomationRule;
use App\Modules\Automation\Data\RuleData;
use App\Modules\Automation\Enums\OffsetUnit;
use App\Modules\Leads\Automation\SendSequenceEmailStep;
use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Leads\Models\EmailSequenceEmail;

/**
 * Writes the automation rule of an email sequence (DES-0025), so the engine
 * plans, sends, stops and logs its emails like every other step. Switching it
 * off cancels what waits. Call it inside the transaction of the change.
 */
class PlanEmailSequence
{
    public function __construct(private readonly SaveAutomationRule $saveAutomationRule) {}

    public function handle(User $actor, EmailSequence $sequence): void
    {
        $conditions = [
            ['condition' => 'pipelines.deal_is_in_stage', 'params' => ['stage_id' => $sequence->stage_id]],
            ['condition' => 'leads.entered_stage_by_work'],
            ['condition' => 'communications.contact_reachable'],
            ['condition' => 'communications.marketing_allowed'],
        ];

        if ($sequence->stops_on_reply) {
            $conditions[] = ['condition' => 'communications.customer_has_not_answered'];
        }

        $this->saveAutomationRule->handle($actor, new RuleData(
            key: $sequence->ruleKey(),
            name: $sequence->name,
            trigger: 'pipelines.deal_entered_stage',
            conditions: $conditions,
            steps: array_values($sequence->emails()->get()->map($this->step(...))->all()),
            isActive: $sequence->is_active && $sequence->archived_at === null,
            description: __('Set under Email sequences.'),
        ));
    }

    /**
     * After an outage only the latest email that is due goes out.
     *
     * @return array{key: string, action: string, params: array<string, mixed>, offset: array<string, mixed>, latest_only: bool}
     */
    private function step(EmailSequenceEmail $email): array
    {
        return [
            'key' => "email_{$email->id}",
            'action' => SendSequenceEmailStep::KEY,
            'params' => ['email_id' => $email->id],
            'offset' => [
                'value' => $email->wait_value,
                'unit' => $email->wait_unit->value,
                'direction' => 'after',
                'anchor' => 'trigger',
                ...($email->wait_unit === OffsetUnit::Days && $email->send_at !== null ? ['at' => $email->send_at] : []),
            ],
            'latest_only' => true,
        ];
    }
}
