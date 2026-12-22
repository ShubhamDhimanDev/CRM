<?php

namespace App\Modules\Pipelines\Database\PackSeeders;

use App\Modules\Pipelines\Actions\CreatePipeline;
use App\Modules\Pipelines\Actions\PipelineKeys;
use App\Modules\Pipelines\Actions\StageRules;
use App\Modules\Pipelines\Contracts\StagePurposeRegistry;
use App\Modules\Pipelines\Data\StageDefinition;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;

/**
 * The `pipelines` pack section (DES-0006, DES-0007 "Pack sections"):
 * pipelines with their stages, record key = pipeline key. A pipeline waits
 * (pending) until every stage purpose it names is registered and every
 * `cf.<key>` required field exists, so the upgrade that ships Quotes or
 * Scheduling seeds it with its purposes. The first pipeline seeded becomes
 * the default. An existing pipeline with the key is adopted as it is.
 */
class PipelinesSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly CreatePipeline $createPipeline,
        private readonly StagePurposeRegistry $purposes,
        private readonly CustomFields $customFields,
    ) {}

    public static function section(): string
    {
        return 'pipelines';
    }

    public static function module(): string
    {
        return PipelinesModule::key();
    }

    public function rules(): array
    {
        $key = ['max:'.PipelineKeys::MAX_LENGTH, 'regex:'.PipelineKeys::PATTERN];

        return [
            'key' => $key,
            'name' => ['required', 'string', 'max:'.StageRules::NAME_MAX],
            'stages' => ['required', 'array', 'list', 'min:3'],
            'stages.*' => ['array:key,name,type,purpose,required_fields'],
            'stages.*.key' => ['required', 'string', ...$key, 'distinct'],
            'stages.*.name' => ['required', 'string', 'max:'.StageRules::NAME_MAX],
            'stages.*.type' => ['required', 'string', 'in:open,won,lost'],
            'stages.*.purpose' => ['nullable', 'string', 'max:50', 'distinct'],
            'stages.*.required_fields' => ['nullable', 'array', 'list'],
            'stages.*.required_fields.*' => ['string'],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        $fieldKeys = [StageRules::VALUE_FIELD];

        foreach ($this->customFields->definitions(Deal::ALIAS) as $field) {
            $fieldKeys[] = 'cf.'.$field->key;
        }

        foreach ($this->stages($item) as $stage) {
            if ($stage->purpose !== null && ! $this->purposes->has($stage->purpose)) {
                return "stage purpose [{$stage->purpose}] does not exist yet";
            }

            foreach ($stage->requiredFields as $field) {
                if (! in_array($field, $fieldKeys, true)) {
                    return "deal field [{$field}] does not exist yet";
                }
            }
        }

        return null;
    }

    public function find(array $item): ?SeededRecord
    {
        $pipeline = Pipeline::query()->where('key', $item['key'])->first();

        return $pipeline === null ? null : SeededRecord::of($pipeline);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        return SeededRecord::of($this->createPipeline->handle(null, (string) $item['name'], $this->stages($item), (string) $item['key']));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<StageDefinition>
     */
    private function stages(array $item): array
    {
        $stages = [];

        foreach (is_array($item['stages'] ?? null) ? $item['stages'] : [] as $stage) {
            if (! is_array($stage)) {
                continue;
            }

            $required = [];

            foreach (is_array($stage['required_fields'] ?? null) ? $stage['required_fields'] : [] as $field) {
                if (is_string($field)) {
                    $required[] = $field;
                }
            }

            $stages[] = new StageDefinition(
                name: is_string($stage['name'] ?? null) ? $stage['name'] : '',
                type: StageType::tryFrom(is_string($stage['type'] ?? null) ? $stage['type'] : '') ?? StageType::Open,
                key: is_string($stage['key'] ?? null) ? $stage['key'] : null,
                purpose: is_string($stage['purpose'] ?? null) ? $stage['purpose'] : null,
                requiredFields: $required,
            );
        }

        return $stages;
    }
}
