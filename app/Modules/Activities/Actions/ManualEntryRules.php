<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Models\Activity;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Shared rules of notes and call logs (DES-0007 K17).
 */
class ManualEntryRules
{
    public const string NOTE = 'activities.note';

    public const string CALL = 'activities.call';

    public const int BODY_MAX = 10000;

    public const int SUMMARY_LENGTH = 120;

    /**
     * @throws ValidationException keyed `body`
     */
    public function body(?string $body, bool $isRequired): ?string
    {
        $body = trim((string) $body);

        if ($body === '') {
            if ($isRequired) {
                throw ValidationException::withMessages(['body' => __('Write the note.')]);
            }

            return null;
        }

        if (mb_strlen($body) > self::BODY_MAX) {
            throw ValidationException::withMessages(['body' => __('Keep it under :max characters.', ['max' => self::BODY_MAX])]);
        }

        return $body;
    }

    /**
     * The first line of a note, for the summary line of the timeline.
     */
    public function summaryOf(string $body): string
    {
        return Str::limit((string) Str::of($body)->squish(), self::SUMMARY_LENGTH);
    }

    /**
     * @throws ValidationException keyed `entry` when it is not of the given type or is deleted
     */
    public function ensureType(Activity $entry, string $type): void
    {
        if ($entry->type !== $type || $entry->trashed()) {
            throw ValidationException::withMessages(['entry' => __('This entry cannot be changed.')]);
        }
    }
}
