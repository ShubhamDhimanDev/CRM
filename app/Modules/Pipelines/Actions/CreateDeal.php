<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Data\DealData;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Events\DealCreated;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\DealStageChange;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a deal (DES-0007 "Deal lifecycle", K1): a captured lead is a
 * deal. The contact is required; the pipeline must be active (default: the
 * default pipeline) and the stage an active open stage of it (default: its
 * first). The owner defaults to the actor, the team to the owner's primary
 * team. Writes the first stage history row; `RecordsAudit` records
 * `pipelines.deal.created`, and `DealCreated` is dispatched after commit.
 * The caller authorises `pipelines.deal.create` and saves custom fields and
 * tags; lead capture calls it with a null actor.
 */
class CreateDeal
{
    public function __construct(private readonly DealRules $rules) {}

    /**
     * @param  User|null  $owner  Null means the actor
     *
     * @throws ValidationException keyed `contact_id`, `pipeline_id`, `stage_id`, `title`, `value`, `owner_id` or `team_id`
     */
    public function handle(?User $actor, DealData $data, ?User $owner = null, ?Team $team = null): Deal
    {
        $contact = Contact::query()->find($data->contactId);

        if ($contact === null) {
            throw ValidationException::withMessages(['contact_id' => __('Choose a contact.')]);
        }

        $title = $this->rules->title($data->title, $contact->display_name);
        $value = $this->rules->value($data->value);
        $ownership = $this->rules->ownership($owner ?? $actor, $team);

        return DB::transaction(function () use ($actor, $data, $contact, $title, $value, $ownership): Deal {
            $pipeline = $this->pipeline($data->pipelineId);
            $stage = $this->stage($pipeline, $data->stageId);
            $now = now();

            $deal = new Deal([
                'title' => $title,
                'contact_id' => $contact->id,
                'pipeline_id' => $pipeline->id,
                'stage_id' => $stage->id,
                'status' => DealStatus::Open,
                'value' => $value,
                'priority' => $data->priority,
                ...$ownership,
                'stage_entered_at' => $now,
                'created_by' => $actor?->id,
            ]);
            $deal->save();

            DealStageChange::query()->create([
                'deal_id' => $deal->id,
                'from_stage_id' => null,
                'to_stage_id' => $stage->id,
                'changed_by' => $actor?->id,
                'changed_at' => $now,
            ]);

            DB::afterCommit(fn () => DealCreated::dispatch($deal->id));

            return $deal;
        });
    }

    /**
     * @throws ValidationException keyed `pipeline_id`
     */
    private function pipeline(?int $id): Pipeline
    {
        $pipeline = $id === null
            ? Pipeline::query()->where('is_default', true)->first()
            : Pipeline::query()->find($id);

        if ($pipeline === null || $pipeline->isArchived()) {
            throw ValidationException::withMessages(['pipeline_id' => $id === null
                ? __('There is no default pipeline. An admin creates one in the pipeline settings.')
                : __('Choose an active pipeline.')]);
        }

        return $pipeline;
    }

    /**
     * @throws ValidationException keyed `stage_id`
     */
    private function stage(Pipeline $pipeline, ?int $id): PipelineStage
    {
        $stage = PipelineStage::query()
            ->where('pipeline_id', $pipeline->id)
            ->where('type', StageType::Open)
            ->whereNull('archived_at')
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            ->orderBy('position')
            ->orderBy('id')
            ->first();

        if ($stage === null) {
            throw ValidationException::withMessages(['stage_id' => __('Choose an open stage of the pipeline.')]);
        }

        return $stage;
    }
}
