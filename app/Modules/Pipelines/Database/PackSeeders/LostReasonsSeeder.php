<?php

namespace App\Modules\Pipelines\Database\PackSeeders;

use App\Modules\Pipelines\Actions\CreateLostReason;
use App\Modules\Pipelines\Actions\LostReasonRules;
use App\Modules\Pipelines\Actions\PipelineKeys;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;

/**
 * The `lost_reasons` pack section (DES-0006, DES-0007 "Pack sections"):
 * record key = reason key, in the order of the file. An existing reason
 * with the key is adopted as it is.
 */
class LostReasonsSeeder implements PackSectionSeeder
{
    public function __construct(private readonly CreateLostReason $createLostReason) {}

    public static function section(): string
    {
        return 'lost_reasons';
    }

    public static function module(): string
    {
        return PipelinesModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['max:'.PipelineKeys::MAX_LENGTH, 'regex:'.PipelineKeys::PATTERN],
            'label' => ['required', 'string', 'max:'.LostReasonRules::LABEL_MAX],
            'requires_note' => ['sometimes', 'boolean'],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        return null;
    }

    public function find(array $item): ?SeededRecord
    {
        $reason = LostReason::query()->where('key', $item['key'])->first();

        return $reason === null ? null : SeededRecord::of($reason);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        return SeededRecord::of($this->createLostReason->handle(
            null,
            (string) $item['label'],
            (bool) ($item['requires_note'] ?? false),
            (string) $item['key'],
        ));
    }
}
