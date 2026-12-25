<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a note (K17): soft, audited and hidden from timelines.
 */
class DeleteNote
{
    public function __construct(private readonly DeleteManualEntry $deleteManualEntry) {}

    /**
     * @throws ValidationException keyed `entry` when it is not a note
     */
    public function handle(?User $actor, Activity $note): void
    {
        $this->deleteManualEntry->handle($actor, $note, ManualEntryRules::NOTE);
    }
}
