<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One selected option of a multi-select custom field on one record
 * (DES-0005 C1). Rows are written only by `Actions\SaveCustomFieldValues`.
 * Morph alias `platform.custom_field_multi_value` (DES-0003 A9).
 *
 * @property int $id
 * @property int $field_id
 * @property int $entity_id
 * @property string $value
 * @property-read CustomField $field
 */
class CustomFieldMultiValue extends Model
{
    /**
     * The table has no timestamps (DES-0005 schema).
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * Nothing is mass assigned: rows are written by `Actions\SaveCustomFieldValues`.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * @return BelongsTo<CustomField, $this>
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(CustomField::class, 'field_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'field_id' => 'integer',
            'entity_id' => 'integer',
        ];
    }
}
