<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Contracts\CustomFieldType;
use App\Modules\Platform\Contracts\CustomFieldTypeRegistry;
use App\Modules\Platform\Database\Factories\CustomFieldFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A custom field definition for one record type (DES-0005 C1, C4).
 *
 * `entity` is a record type alias from `Contracts\RecordTypeRegistry`;
 * `key` is unique per entity. `key` and `type` never change once created,
 * and fields are archived, never deleted. Select option `value`s never
 * change either; options are archived instead. Definitions are written only
 * by the Platform custom field Actions, which validate and audit every
 * change, and read through `Contracts\CustomFields` (cached). Morph alias
 * `platform.custom_field` (DES-0003 A9).
 *
 * @property int $id
 * @property string $entity
 * @property string $key
 * @property string $label
 * @property string $type
 * @property array<string, mixed>|null $config
 * @property list<array{value: string, label: string, colour?: string|null, archived?: bool}>|null $options
 * @property bool $is_required
 * @property string|null $help_text
 * @property string|null $group
 * @property int $position
 * @property bool $show_on_documents
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 * @property-read User|null $updater
 */
#[Fillable([
    'entity',
    'key',
    'label',
    'type',
    'config',
    'options',
    'is_required',
    'help_text',
    'group',
    'position',
    'show_on_documents',
    'archived_at',
    'created_by',
    'updated_by',
])]
#[UseFactory(CustomFieldFactory::class)]
class CustomField extends Model
{
    /** @use HasFactory<CustomFieldFactory> */
    use HasFactory;

    /**
     * The registered type of this field.
     */
    public function fieldType(): CustomFieldType
    {
        return app(CustomFieldTypeRegistry::class)->get($this->type);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * A config setting, for example `max_length`; null when not set.
     */
    public function configValue(string $name): mixed
    {
        return $this->config[$name] ?? null;
    }

    /**
     * The option values, in their stored order.
     *
     * @return list<string>
     */
    public function optionValues(bool $includeArchived = false): array
    {
        $values = [];

        foreach ($this->options ?? [] as $option) {
            if ($includeArchived || ! ($option['archived'] ?? false)) {
                $values[] = $option['value'];
            }
        }

        return $values;
    }

    /**
     * The label of an option value; null when the field has no such option.
     */
    public function optionLabel(string $value): ?string
    {
        foreach ($this->options ?? [] as $option) {
            if ($option['value'] === $value) {
                return $option['label'];
            }
        }

        return null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Fields of one record type.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forEntity(Builder $query, string $entity): void
    {
        $query->where('entity', $entity);
    }

    /**
     * Fields that are not archived.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'options' => 'array',
            'is_required' => 'boolean',
            'position' => 'integer',
            'show_on_documents' => 'boolean',
            'archived_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
