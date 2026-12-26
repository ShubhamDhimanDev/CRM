<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Data\TimelineTarget;
use App\Modules\Activities\Models\Activity;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a note to a record's timeline (DES-0007 K17). The caller checks that
 * the author may view the record.
 */
class AddNote
{
    public function __construct(
        private readonly ManualEntryRules $rules,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * @throws ValidationException keyed `body`
     */
    public function handle(User $author, TimelineTarget $target, Model $record, ?string $body): Activity
    {
        $body = (string) $this->rules->body($body, isRequired: true);

        return DB::transaction(function () use ($author, $target, $record, $body): Activity {
            $this->ensureNotErased->handle($target->contactIdOf($record), 'body');

            return $this->recordTimelineEntry->handle(new TimelineEntry(
                type: ManualEntryRules::NOTE,
                subject: $record,
                summary: $this->rules->summaryOf($body),
                context: $record,
                contactId: $target->contactIdOf($record),
                actor: $author,
                body: $body,
            ));
        });
    }
}
