<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\LostReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a lost reason at the end of the list (DES-0007 "Pipelines", #35).
 * The key comes from the label and never changes. Audited through
 * `RecordsAudit`. The caller authorises `pipelines.pipeline.update`; packs
 * call it with a null actor and their own key.
 */
class CreateLostReason
{
    public function __construct(
        private readonly PipelineKeys $keys,
        private readonly LostReasonRules $rules,
    ) {}

    /**
     * @throws ValidationException keyed `label` or `key`
     */
    public function handle(?User $actor, string $label, bool $requiresNote = false, ?string $key = null): LostReason
    {
        $label = $this->rules->label($label);

        return DB::transaction(function () use ($label, $requiresNote, $key): LostReason {
            LostReason::query()->lockForUpdate()->get(['id']);

            $reason = new LostReason([
                'key' => $this->keys->keyFor($key, $label, fn (string $candidate): bool => LostReason::query()->where('key', $candidate)->exists(), 'reason'),
                'label' => $label,
                'requires_note' => $requiresNote,
                'position' => (int) LostReason::query()->max('position') + 1,
            ]);
            $reason->save();

            return $reason;
        });
    }
}
