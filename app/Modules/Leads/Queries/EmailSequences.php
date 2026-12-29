<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Leads\Models\EmailSequenceEmail;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;

/**
 * Email sequences as the admin pages show them (DES-0025), by name, with how
 * many of their emails went out and were opened.
 */
class EmailSequences
{
    /**
     * @return list<array{id: int, name: string, stage: string, isStageGone: bool, isActive: bool, stopsOnReply: bool, emails: int, sent: int, opened: int}>
     */
    public function handle(): array
    {
        return array_values(EmailSequence::query()
            ->whereNull('archived_at')
            ->with(['stage.pipeline', 'emails'])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(function (EmailSequence $sequence): array {
                $counts = array_map($this->counts(...), $sequence->emails->all());

                return [
                    'id' => $sequence->id,
                    'name' => $sequence->name,
                    'stage' => $this->label($sequence->stage),
                    'isStageGone' => $this->isGone($sequence->stage),
                    'isActive' => $sequence->is_active,
                    'stopsOnReply' => $sequence->stops_on_reply,
                    'emails' => count($counts),
                    'sent' => array_sum(array_column($counts, 'sent')),
                    'opened' => array_sum(array_column($counts, 'opened')),
                ];
            })
            ->all());
    }

    /**
     * One sequence for its form.
     *
     * @return array{id: int, name: string, stage_id: string, stops_on_reply: bool, isActive: bool, emails: list<array{id: int, wait_value: int, wait_unit: string, send_at: string|null, subject: string, body: string, sent: int, opened: int}>}
     */
    public function form(EmailSequence $sequence): array
    {
        return [
            'id' => $sequence->id,
            'name' => $sequence->name,
            'stage_id' => (string) $sequence->stage_id,
            'stops_on_reply' => $sequence->stops_on_reply,
            'isActive' => $sequence->is_active,
            'emails' => array_map(fn (EmailSequenceEmail $email): array => [
                'id' => $email->id,
                'wait_value' => $email->wait_value,
                'wait_unit' => $email->wait_unit->value,
                'send_at' => $email->send_at,
                'subject' => $email->subject,
                'body' => $email->body,
                ...$this->counts($email),
            ], array_values($sequence->emails->all())),
        ];
    }

    /**
     * The stages a sequence can start in, by pipeline; the one it has stays
     * on offer when it was archived.
     *
     * @return list<array{value: string, label: string}>
     */
    public function stages(?EmailSequence $sequence = null): array
    {
        $options = [];

        foreach (Pipeline::query()->with('stages')->orderBy('position')->orderBy('id')->get() as $pipeline) {
            foreach ($pipeline->stages as $stage) {
                $stage->setRelation('pipeline', $pipeline);

                if (! $this->isGone($stage) || $stage->id === $sequence?->stage_id) {
                    $options[] = ['value' => (string) $stage->id, 'label' => $this->label($stage)];
                }
            }
        }

        return $options;
    }

    /**
     * @return array{sent: int, opened: int}
     */
    private function counts(EmailSequenceEmail $email): array
    {
        $sent = CustomerMessage::query()
            ->whereLike('idempotency_key', $email->messageKey().'%')
            ->where('status', MessageStatus::Sent);

        return ['sent' => (clone $sent)->count(), 'opened' => $sent->whereNotNull('opened_at')->count()];
    }

    private function label(PipelineStage $stage): string
    {
        return "{$stage->pipeline->name}: {$stage->name}";
    }

    private function isGone(PipelineStage $stage): bool
    {
        return $stage->archived_at !== null || $stage->pipeline->archived_at !== null;
    }
}
