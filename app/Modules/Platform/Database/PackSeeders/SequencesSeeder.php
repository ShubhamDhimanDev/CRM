<?php

namespace App\Modules\Platform\Database\PackSeeders;

use App\Modules\Platform\Actions\UpdateNumberSequence;
use App\Modules\Platform\Contracts\NumberSequenceRegistry;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;
use App\Modules\Platform\Enums\ResetPeriod;
use App\Modules\Platform\Models\NumberSequence;
use App\Modules\Platform\PlatformModule;

/**
 * The `sequences` pack section (DES-0006, DES-0009): the numbering patterns
 * an install starts with, record key = sequence key. A sequence that already
 * gives out numbers is adopted as it is, and one no module registered waits.
 */
class SequencesSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly NumberSequenceRegistry $sequences,
        private readonly UpdateNumberSequence $updateNumberSequence,
    ) {}

    public static function section(): string
    {
        return 'sequences';
    }

    public static function module(): string
    {
        return PlatformModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['max:64'],
            'pattern' => ['required', 'string', 'max:100'],
            'reset_period' => ['sometimes', 'string', 'in:'.implode(',', array_column(ResetPeriod::cases(), 'value'))],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        $key = (string) $item['key'];

        return $this->sequences->has($key) ? null : "no module registered the number sequence [{$key}]";
    }

    public function find(array $item): ?SeededRecord
    {
        $sequence = NumberSequence::query()->where('key', $item['key'])->first();

        return $sequence === null ? null : SeededRecord::of($sequence);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        return SeededRecord::of($this->updateNumberSequence->handle(
            null,
            (string) $item['key'],
            (string) $item['pattern'],
            ResetPeriod::from((string) ($item['reset_period'] ?? ResetPeriod::Never->value)),
        ));
    }
}
