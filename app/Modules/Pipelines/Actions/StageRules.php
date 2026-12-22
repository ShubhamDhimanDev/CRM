<?php

namespace App\Modules\Pipelines\Actions;

use App\Modules\Pipelines\Contracts\StagePurposeRegistry;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Contracts\CustomFields;
use Illuminate\Validation\ValidationException;

/**
 * The rules every stage change keeps (DES-0007 "Pipelines", #22, K13):
 * names, purposes (registered, on open stages, one stage per pipeline),
 * required fields (`value` and the deal's active `cf.<key>` fields), and
 * the board order: open stages first, then won, then lost.
 */
class StageRules
{
    public const int NAME_MAX = 100;

    public const string VALUE_FIELD = 'value';

    public function __construct(
        private readonly StagePurposeRegistry $purposes,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @throws ValidationException keyed `name`
     */
    public function name(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw ValidationException::withMessages(['name' => __('Enter a name of at most :max characters.', ['max' => self::NAME_MAX])]);
        }

        return $name;
    }

    /**
     * A purpose that may be given to the stage, or null for none. A stage
     * that keeps the purpose it has passes even when the purpose's module is
     * now off.
     *
     * @throws ValidationException keyed `purpose`
     */
    public function purpose(?string $purpose, StageType $type, Pipeline $pipeline, ?PipelineStage $stage = null): ?string
    {
        if ($purpose === null || $purpose === '') {
            return null;
        }

        if ($type !== StageType::Open) {
            throw ValidationException::withMessages(['purpose' => __('Only open stages take a purpose.')]);
        }

        $keeps = $stage !== null && $stage->purpose === $purpose;

        if (! $keeps && ! $this->purposes->isAvailable($purpose)) {
            throw ValidationException::withMessages(['purpose' => __('Choose a purpose from the list.')]);
        }

        $taken = PipelineStage::query()
            ->where('pipeline_id', $pipeline->id)
            ->where('purpose', $purpose)
            ->whereNull('archived_at')
            ->when($stage !== null, fn ($query) => $query->whereKeyNot($stage?->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['purpose' => __('Another stage of this pipeline already has this purpose.')]);
        }

        return $purpose;
    }

    /**
     * The required field keys, without duplicates, in the order given.
     *
     * @param  list<string>  $fields
     * @return list<string>
     *
     * @throws ValidationException keyed `required_fields`
     */
    public function requiredFields(array $fields): array
    {
        $allowed = [self::VALUE_FIELD];

        foreach ($this->customFields->definitions(Deal::ALIAS) as $field) {
            $allowed[] = 'cf.'.$field->key;
        }

        $kept = [];

        foreach ($fields as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages(['required_fields' => __('[:field] is not a field of deals.', ['field' => $field])]);
            }

            if (! in_array($field, $kept, true)) {
                $kept[] = $field;
            }
        }

        return $kept;
    }

    /**
     * Renumbers the pipeline's stages 1, 2, 3, ...: open stages (archived
     * ones included) in the given order, else their current order, then won,
     * then lost. Written without model events: the caller audits the change.
     *
     * @param  list<int>|null  $openOrder  Ids of every open stage of the pipeline
     */
    public function renumber(Pipeline $pipeline, ?array $openOrder = null): void
    {
        $stages = PipelineStage::query()->where('pipeline_id', $pipeline->id)->orderBy('position')->orderBy('id')->get(['id', 'type', 'position']);
        $open = $stages->filter(fn (PipelineStage $stage): bool => $stage->type === StageType::Open);

        if ($openOrder !== null) {
            $open = $open->sortBy(fn (PipelineStage $stage): int|false => array_search($stage->id, $openOrder, true));
        }

        $ordered = [
            ...$open->values()->all(),
            ...$stages->filter(fn (PipelineStage $stage): bool => $stage->type === StageType::Won)->values()->all(),
            ...$stages->filter(fn (PipelineStage $stage): bool => $stage->type === StageType::Lost)->values()->all(),
        ];

        foreach ($ordered as $index => $stage) {
            if ($stage->position !== $index + 1) {
                PipelineStage::query()->whereKey($stage->id)->update(['position' => $index + 1]);
            }
        }
    }

    /**
     * The keys of the pipeline's stages in board order, for audit entries.
     *
     * @return list<string>
     */
    public function keysInOrder(Pipeline $pipeline): array
    {
        $keys = [];

        foreach (PipelineStage::query()->where('pipeline_id', $pipeline->id)->orderBy('position')->orderBy('id')->get(['key']) as $stage) {
            $keys[] = $stage->key;
        }

        return $keys;
    }
}
