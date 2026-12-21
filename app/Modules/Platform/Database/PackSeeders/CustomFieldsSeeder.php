<?php

namespace App\Modules\Platform\Database\PackSeeders;

use App\Modules\Platform\Actions\CreateCustomField;
use App\Modules\Platform\Contracts\CustomFieldTypeRegistry;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\PlatformModule;

/**
 * The `custom_fields` pack section (DES-0006, DES-0005): field definitions
 * per record type, record key = `<entity>:<field key>`.
 *
 * An item for a record type (or field type) that is not registered yet is
 * pending until the module that owns it ships. A field with the same key on
 * the entity, archived or not, is adopted; otherwise it is created through
 * `CreateCustomField`, which validates the definition fully.
 */
class CustomFieldsSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly RecordTypeRegistry $recordTypes,
        private readonly CustomFieldTypeRegistry $fieldTypes,
        private readonly CreateCustomField $createCustomField,
    ) {}

    public static function section(): string
    {
        return 'custom_fields';
    }

    public static function module(): string
    {
        return PlatformModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'entity' => ['required', 'string', 'max:100'],
            'label' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string'],
            'config' => ['nullable', 'array'],
            'options' => ['nullable', 'array', 'list'],
            'is_required' => ['boolean'],
            'help_text' => ['nullable', 'string', 'max:255'],
            'group' => ['nullable', 'string', 'max:100'],
            'show_on_documents' => ['boolean'],
        ];
    }

    public function recordKey(array $item): string
    {
        return $item['entity'].':'.$item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        if (! $this->recordTypes->supportsCustomFields((string) $item['entity'])) {
            return "record type [{$item['entity']}] does not exist yet";
        }

        if (! $this->fieldTypes->has((string) $item['type'])) {
            return "field type [{$item['type']}] does not exist yet";
        }

        return null;
    }

    public function find(array $item): ?SeededRecord
    {
        $field = CustomField::query()->where('entity', $item['entity'])->where('key', $item['key'])->first();

        return $field === null ? null : SeededRecord::of($field);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        /** @var array<string, mixed>|null $config */
        $config = $item['config'] ?? null;
        /** @var list<array{value: string, label: string, colour?: string|null, archived?: bool}>|null $options */
        $options = $item['options'] ?? null;

        $field = $this->createCustomField->handle(null, new CustomFieldData(
            entity: (string) $item['entity'],
            key: (string) $item['key'],
            label: (string) $item['label'],
            type: (string) $item['type'],
            config: $config,
            options: $options,
            isRequired: (bool) ($item['is_required'] ?? false),
            helpText: is_string($item['help_text'] ?? null) ? $item['help_text'] : null,
            group: is_string($item['group'] ?? null) ? $item['group'] : null,
            showOnDocuments: (bool) ($item['show_on_documents'] ?? false),
        ));

        return SeededRecord::of($field);
    }
}
