<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\CustomFieldType;
use App\Modules\Platform\Contracts\CustomFieldTypes\DateType;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\CustomFieldMultiValue;
use App\Modules\Platform\Models\CustomFieldValue;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The `Contracts\CustomFields` implementation (DES-0005 "Definitions cache").
 *
 * Every definition is loaded with one query and cached as plain attribute
 * arrays (the cache unserialises no objects) under
 * `platform:custom-fields:{version}`; `forget()` replaces the version, so a
 * change is seen everywhere at the next read. Bound as a scoped instance,
 * so definitions are memoised per request and per queued job. Like the
 * settings reader, the cache is written only after commit and the memo is
 * dropped on rollback (`Listeners\ForgetCustomFieldsOnRollback`), so values
 * that were never committed are never served.
 */
final class CustomFieldDefinitions implements CustomFields
{
    public const string VERSION_KEY = 'platform:custom-fields:version';

    public const string CACHE_KEY_PREFIX = 'platform:custom-fields:';

    /**
     * Cached definitions of an old version expire on their own after this many seconds.
     */
    private const int CACHE_SECONDS = 86400;

    /**
     * Every definition grouped by entity, in layout order, once loaded.
     *
     * @var array<string, Collection<int, CustomField>>|null
     */
    private ?array $byEntity = null;

    public function __construct(private readonly Cache $cache) {}

    public function definitions(string $entity, bool $withArchived = false): Collection
    {
        $fields = $this->all()[$entity] ?? new Collection;

        return $withArchived ? $fields : $fields->reject(fn (CustomField $field): bool => $field->isArchived())->values();
    }

    public function field(string $entity, string $key): ?CustomField
    {
        return $this->definitions($entity, withArchived: true)->first(fn (CustomField $field): bool => $field->key === $key);
    }

    public function rulesFor(string $entity, ?Model $record = null): array
    {
        $current = $record?->exists === true ? $this->valuesFor($record) : [];
        $rules = ['custom_fields' => ['array']];

        foreach ($this->definitions($entity) as $field) {
            $rules['custom_fields.'.$field->key] = [
                'bail',
                $field->is_required ? 'required' : 'nullable',
                ...$field->fieldType()->valueRules($field, $current[$field->key] ?? null),
            ];
        }

        return $rules;
    }

    public function attributesFor(string $entity): array
    {
        $attributes = [];

        foreach ($this->definitions($entity, withArchived: true) as $field) {
            $attributes['custom_fields.'.$field->key] = $field->label;
        }

        return $attributes;
    }

    public function valuesFor(Model $record): array
    {
        if (! in_array(HasCustomFields::class, class_uses_recursive($record), true)) {
            throw new InvalidArgumentException('['.$record::class.'] does not use '.HasCustomFields::class.'.');
        }

        $record->loadMissing(['customFieldValues', 'customFieldMultiValues']);

        /** @var Collection<int, CustomFieldValue> $singles */
        $singles = $record->getRelation('customFieldValues');
        /** @var Collection<int, CustomFieldMultiValue> $multis */
        $multis = $record->getRelation('customFieldMultiValues');

        $singlesByField = $singles->keyBy('field_id');
        $values = [];

        foreach ($this->definitions($record->getMorphClass()) as $field) {
            $type = $field->fieldType();

            $stored = $type->storage() === CustomFieldStorage::Multi
                ? $multis->where('field_id', $field->id)->pluck('value')->all()
                : $singlesByField->get($field->id)?->storedValue($type->storage());

            $values[$field->key] = $type->fromStorage($stored, $field);
        }

        return $values;
    }

    public function layoutFor(string $entity, ?Model $record = null): array
    {
        $values = $record?->exists === true ? $this->valuesFor($record) : [];
        $layout = [];

        foreach ($this->definitions($entity) as $field) {
            $type = $field->fieldType();
            $current = (array) ($values[$field->key] ?? []);
            $options = [];

            foreach ($field->options ?? [] as $option) {
                $isArchived = $option['archived'] ?? false;

                if (! $isArchived || in_array($option['value'], $current, true)) {
                    $options[] = [
                        'value' => $option['value'],
                        'label' => $option['label'],
                        'colour' => $option['colour'] ?? null,
                        'archived' => $isArchived,
                    ];
                }
            }

            $layout[] = [
                'key' => $field->key,
                'label' => $field->label,
                'input' => $type->input(),
                'display' => $type->display(),
                'isRequired' => $field->is_required,
                'helpText' => $field->help_text,
                'group' => $field->group,
                'options' => $options,
                'limits' => [
                    'maxLength' => $this->wholeNumber($field, 'max_length'),
                    'min' => $this->bound($field, $type, 'min'),
                    'max' => $this->bound($field, $type, 'max'),
                    'decimals' => $this->wholeNumber($field, 'decimals'),
                    'maxSelections' => $this->wholeNumber($field, 'max_selections'),
                ],
            ];
        }

        return $layout;
    }

    public function documentValues(Model $record): array
    {
        if (app(RecordTypeRegistry::class)->get($record->getMorphClass())?->onDocuments !== true) {
            return [];
        }

        $fields = $this->definitions($record->getMorphClass())->filter(fn (CustomField $field): bool => $field->show_on_documents);

        if ($fields->isEmpty()) {
            return [];
        }

        $values = $this->valuesFor($record);
        $regional = app(Settings::class)->get(RegionalSettings::class);
        $printed = [];

        foreach ($fields as $field) {
            $value = $values[$field->key] ?? null;
            $formatted = $value === null || $value === [] ? '' : $field->fieldType()->format($value, $field, $regional);

            if (trim($formatted) !== '') {
                $printed[] = ['key' => $field->key, 'label' => $field->label, 'value' => $formatted];
            }
        }

        return $printed;
    }

    public function forget(): void
    {
        $this->cache->forever(self::VERSION_KEY, Str::random(32));
        $this->forgetMemoised();
    }

    public function forgetMemoised(): void
    {
        $this->byEntity = null;
    }

    private function wholeNumber(CustomField $field, string $setting): ?int
    {
        $value = $field->configValue($setting);

        return is_int($value) ? $value : null;
    }

    /**
     * The lowest or highest value of a number or date field.
     */
    private function bound(CustomField $field, CustomFieldType $type, string $setting): ?string
    {
        $value = $field->configValue($setting);

        if (! is_scalar($value) || $value === '') {
            return null;
        }

        return $type instanceof DateType ? $type->resolveBound((string) $value) : (string) $value;
    }

    /**
     * @return array<string, Collection<int, CustomField>>
     */
    private function all(): array
    {
        if ($this->byEntity !== null) {
            return $this->byEntity;
        }

        $version = $this->currentVersion();
        $cached = $version === null ? null : $this->cache->get(self::CACHE_KEY_PREFIX.$version);

        if (is_array($cached)) {
            /** @var list<array<string, mixed>> $cached */
            $rows = $cached;
        } else {
            $rows = CustomField::query()->orderBy('position')->orderBy('id')->get()
                ->map(fn (CustomField $field): array => $field->getAttributes())
                ->all();

            if ($version !== null) {
                DB::afterCommit(fn () => $this->cache->put(self::CACHE_KEY_PREFIX.$version, $rows, self::CACHE_SECONDS));
            }
        }

        return $this->byEntity = CustomField::hydrate($rows)
            ->groupBy('entity')
            ->map(fn (Collection $fields): Collection => $fields->values()->toBase())
            ->all();
    }

    /**
     * The current version token, created on first use; null when the cache
     * cannot keep one (nothing is cached then).
     */
    private function currentVersion(): ?string
    {
        $version = $this->cache->get(self::VERSION_KEY);

        if (! is_string($version) || $version === '') {
            $this->cache->add(self::VERSION_KEY, Str::random(32));
            $version = $this->cache->get(self::VERSION_KEY);
        }

        return is_string($version) && $version !== '' ? $version : null;
    }
}
