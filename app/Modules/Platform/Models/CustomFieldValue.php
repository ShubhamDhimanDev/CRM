<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\CustomFieldStorage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The single value of one custom field on one record (DES-0005 C1, C3).
 *
 * Exactly one `value_*` column is filled, chosen by the field type; an empty
 * value has no row. `entity_id` has no foreign key and is shared across
 * record types, so every query includes `field_id`. Rows are written only by
 * `Actions\SaveCustomFieldValues` and read through
 * `Contracts\Concerns\HasCustomFields`. `value_date` has no date cast: it is
 * read and written as a `Y-m-d` string (DES-0005 "Dates"). Morph alias
 * `platform.custom_field_value` (DES-0003 A9).
 *
 * @property int $id
 * @property int $field_id
 * @property int $entity_id
 * @property string|null $value_string
 * @property string|null $value_number
 * @property string|null $value_date
 * @property bool|null $value_bool
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read CustomField $field
 */
class CustomFieldValue extends Model
{
    /**
     * Nothing is mass assigned: values are written with `upsert()`.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * The stored value in the given storage's column.
     */
    public function storedValue(CustomFieldStorage $storage): mixed
    {
        $column = $storage->column();

        return $column === null ? null : $this->getAttribute($column);
    }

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
            'value_number' => 'decimal:6',
            'value_bool' => 'boolean',
        ];
    }
}
