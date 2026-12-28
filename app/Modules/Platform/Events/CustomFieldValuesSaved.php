<?php

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Custom field values of a record changed; dispatched after commit by
 * `Actions\SaveCustomFieldValues` (DES-0021 "Scoring"). Carries the record
 * and the keys, not the values.
 */
final readonly class CustomFieldValuesSaved
{
    use Dispatchable;

    /**
     * @param  string  $entity  The record's morph alias, for example `pipelines.deal`
     * @param  list<string>  $changedKeys
     */
    public function __construct(
        public string $entity,
        public int $entityId,
        public array $changedKeys,
    ) {}
}
