<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Events\DealStageChanged;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\DealStageChange;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Contracts\CustomFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What every stage change of a deal shares (DES-0007 "Deal lifecycle"): the
 * checks, and writing the change. Call it inside the Action's transaction.
 */
class DealMoves
{
    public function __construct(
        private readonly CustomFields $customFields,
        private readonly DealTimeline $timeline,
    ) {}

    /**
     * The deal's current row, locked.
     *
     * @throws ValidationException keyed `deal` when it is won or lost
     */
    public function lockedOpenDeal(Deal $deal): Deal
    {
        $deal = $this->locked($deal);

        if ($deal->status !== DealStatus::Open) {
            throw ValidationException::withMessages(['deal' => __(':deal is already closed.', ['deal' => $deal->title])]);
        }

        return $deal;
    }

    public function locked(Deal $deal): Deal
    {
        return Deal::query()->lockForUpdate()->findOrFail($deal->id);
    }

    /**
     * Every field the stage requires must hold a value; 0 and "no" are
     * values. A required custom field that was archived since is ignored,
     * because nobody can fill it.
     *
     * @throws ValidationException keyed like the deal form: `value`, `custom_fields.<key>`
     */
    public function ensureRequiredFields(Deal $deal, PipelineStage $stage): void
    {
        $required = $stage->required_fields ?? [];

        if ($required === []) {
            return;
        }

        $values = $deal->customFields();
        $errors = [];

        if (in_array(StageRules::VALUE_FIELD, $required, true) && $deal->value === null) {
            $errors['value'] = __('Enter the value to move to :stage.', ['stage' => $stage->name]);
        }

        foreach ($this->customFields->definitions(Deal::ALIAS) as $field) {
            if (in_array('cf.'.$field->key, $required, true) && in_array($values[$field->key] ?? null, [null, '', []], true)) {
                $errors['custom_fields.'.$field->key] = __('Fill in :field to move to :stage.', ['field' => $field->label, 'stage' => $stage->name]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Puts the locked deal in the stage, with its history row and timeline
     * entry; `RecordsAudit` audits it and `DealStageChanged` follows after
     * commit.
     */
    public function enter(Deal $deal, PipelineStage $stage, ?User $actor): Deal
    {
        $from = $this->place($deal, $stage, $actor);

        $this->timeline->stageChanged($deal, $from, $stage, $actor);

        DB::afterCommit(fn () => DealStageChanged::dispatch($deal->id, $from->id, $stage->id));

        return $deal;
    }

    /**
     * Saves the locked deal in the stage, with the status of its type and
     * the history row; other changes made to the deal are saved with it. The
     * caller writes the timeline entry and dispatches the event.
     *
     * @return PipelineStage The stage it left
     */
    public function place(Deal $deal, PipelineStage $stage, ?User $actor): PipelineStage
    {
        $from = PipelineStage::query()->findOrFail($deal->stage_id);
        $now = now()->toImmutable();

        $deal->pipeline_id = $stage->pipeline_id;
        $deal->stage_id = $stage->id;
        $deal->status = $stage->type->dealStatus();
        $deal->stage_entered_at = $now;
        $deal->save();

        DealStageChange::query()->create([
            'deal_id' => $deal->id,
            'from_stage_id' => $from->id,
            'to_stage_id' => $stage->id,
            'changed_by' => $actor?->id,
            'changed_at' => $now,
        ]);

        return $from;
    }
}
