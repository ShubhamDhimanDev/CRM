<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a call log (K17): soft, audited and hidden from timelines. The
 * deal's first contact time stays.
 */
class DeleteCallLog
{
    public function __construct(private readonly DeleteManualEntry $deleteManualEntry) {}

    /**
     * @throws ValidationException keyed `entry` when it is not a call log
     */
    public function handle(?User $actor, Activity $callLog): void
    {
        $this->deleteManualEntry->handle($actor, $callLog, ManualEntryRules::CALL);
    }
}
