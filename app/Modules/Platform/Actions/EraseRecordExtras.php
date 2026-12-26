<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Data\RecordIds;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\DB;

/**
 * Removes the custom field values of records, archived fields included, and
 * their tags when asked to, without an audit entry that would repeat them
 * (DES-0013). Only erasing personal data calls it, in its transaction;
 * everything else goes through `SaveCustomFieldValues` and `SyncRecordTags`.
 */
class EraseRecordExtras
{
    /**
     * @param  string  $alias  The record type, for example `contacts.contact`
     * @param  list<int>  $ids
     */
    public function handle(string $alias, array $ids, bool $withTags = false): void
    {
        $fields = CustomField::query()->where('entity', $alias)->pluck('id')->all();

        foreach (array_chunk($ids, RecordIds::CHUNK) as $chunk) {
            foreach ($fields === [] ? [] : ['custom_field_values', 'custom_field_multi_values'] as $table) {
                DB::table($table)->whereIn('field_id', $fields)->whereIn('entity_id', $chunk)->delete();
            }

            if ($withTags) {
                DB::table('taggables')->where('taggable_type', $alias)->whereIn('taggable_id', $chunk)->delete();
            }
        }
    }
}
