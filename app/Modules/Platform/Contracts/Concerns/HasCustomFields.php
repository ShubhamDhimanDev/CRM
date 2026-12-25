<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Models\User;
use App\Modules\Platform\Actions\SaveCustomFieldValues;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\CustomFieldMultiValue;
use App\Modules\Platform\Models\CustomFieldValue;
use App\Modules\Platform\Queries\CustomFieldQuery;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Reads and writes a record's custom field values (DES-0005 "Custom field
 * service and rules").
 *
 * The record's entity is its morph alias, so the model needs one
 * (DES-0003 A9) and a `Data\RecordType` with `customFields` in the record
 * type registry. Values live in the shared value tables, whose `entity_id`
 * is the same for a deal and a contact, so both relations are limited to the
 * fields of this record's entity.
 *
 * Deleting the record purges its values; a soft delete keeps them, so a
 * restored record gets them back. Lists filter and sort by custom fields
 * with the `whereCustomField()` and `orderByCustomField()` scopes
 * (`Queries\CustomFieldQuery`).
 *
 * @mixin Model
 */
trait HasCustomFields
{
    public static function bootHasCustomFields(): void
    {
        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::registerModelEvent('forceDeleted', function (self $model): void {
                $model->purgeCustomFieldValues();
            });

            return;
        }

        static::deleted(function (self $model): void {
            $model->purgeCustomFieldValues();
        });
    }

    /**
     * The record's single values (text, number, date, select, boolean).
     *
     * @return HasMany<CustomFieldValue, $this>
     */
    public function customFieldValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class, 'entity_id')
            ->whereIn('field_id', $this->customFieldIdsQuery());
    }

    /**
     * The record's selected multi-select options, one row each.
     *
     * @return HasMany<CustomFieldMultiValue, $this>
     */
    public function customFieldMultiValues(): HasMany
    {
        return $this->hasMany(CustomFieldMultiValue::class, 'entity_id')
            ->whereIn('field_id', $this->customFieldIdsQuery());
    }

    /**
     * The PHP value of one custom field, archived or not: null (an empty
     * list for multi-select) when nothing is stored.
     *
     * @throws InvalidArgumentException when the entity has no field with this key
     */
    public function customField(string $key): mixed
    {
        $field = app(CustomFields::class)->field($this->getMorphClass(), $key)
            ?? throw new InvalidArgumentException("[{$this->getMorphClass()}] has no custom field [{$key}].");

        $type = $field->fieldType();

        if ($type->storage() === CustomFieldStorage::Multi) {
            return $type->fromStorage($this->customFieldMultiValues->where('field_id', $field->id)->pluck('value')->all(), $field);
        }

        return $type->fromStorage($this->customFieldValues->firstWhere('field_id', $field->id)?->storedValue($type->storage()), $field);
    }

    /**
     * The PHP values of every active field of the entity, keyed by field key.
     *
     * @return array<string, mixed>
     */
    public function customFields(): array
    {
        return app(CustomFields::class)->valuesFor($this);
    }

    /**
     * Validates and saves the given values (keyed by field key) through
     * `Actions\SaveCustomFieldValues`; keys left out keep their values.
     *
     * @param  array<string, mixed>  $values
     * @param  bool  $requiresAll  Whether required fields must hold a value after the save
     *
     * @throws ValidationException keyed `custom_fields.<key>`
     */
    public function saveCustomFields(array $values, ?User $actor = null, bool $requiresAll = true): void
    {
        app(SaveCustomFieldValues::class)->handle($this, $values, $actor, $requiresAll);
    }

    /**
     * Only records whose custom field matches (`Queries\CustomFieldQuery::filter()`).
     *
     * @param  Builder<self>  $query
     *
     * @throws InvalidArgumentException when the field is unknown or archived, or the operator or value does not fit its type
     */
    #[Scope]
    protected function whereCustomField(Builder $query, string $key, FilterOperator $operator, mixed $value = null): void
    {
        app(CustomFieldQuery::class)->filter($query, $key, $operator, $value);
    }

    /**
     * Orders by a custom field, records without a value last
     * (`Queries\CustomFieldQuery::sort()`).
     *
     * @param  Builder<self>  $query
     * @param  string  $direction  `asc` or `desc`
     *
     * @throws InvalidArgumentException when the field is unknown, archived or multi-select
     */
    #[Scope]
    protected function orderByCustomField(Builder $query, string $key, string $direction = 'asc'): void
    {
        app(CustomFieldQuery::class)->sort($query, $key, $direction);
    }

    /**
     * Deletes every stored value of this record. Bulk deletes that bypass
     * model events must purge values themselves (DES-0005 "Writes").
     */
    public function purgeCustomFieldValues(): void
    {
        CustomFieldValue::query()->where('entity_id', $this->getKey())->whereIn('field_id', $this->customFieldIdsQuery())->delete();
        CustomFieldMultiValue::query()->where('entity_id', $this->getKey())->whereIn('field_id', $this->customFieldIdsQuery())->delete();

        $this->unsetRelation('customFieldValues');
        $this->unsetRelation('customFieldMultiValues');
    }

    /**
     * The ids of this entity's fields, as a subquery.
     *
     * @return Builder<CustomField>
     */
    protected function customFieldIdsQuery(): Builder
    {
        return CustomField::query()->select('id')->where('entity', $this->getMorphClass());
    }
}
