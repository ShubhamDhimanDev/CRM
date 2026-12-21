<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\CustomFieldTypeRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Models\CustomField;

/**
 * What the custom fields admin page shows (TASK-0030): the record types
 * that take custom fields, one type's fields and the field types to choose
 * from.
 */
class CustomFieldList
{
    public function __construct(
        private readonly CustomFields $customFields,
        private readonly CustomFieldTypeRegistry $types,
        private readonly RecordTypeRegistry $recordTypes,
    ) {}

    /**
     * @return list<array{alias: string, label: string, pluralLabel: string, onDocuments: bool}>
     */
    public function recordTypes(): array
    {
        $recordTypes = [];

        foreach ($this->recordTypes->withCustomFields() as $type) {
            $recordTypes[] = [
                'alias' => $type->alias,
                'label' => $type->label,
                'pluralLabel' => $type->pluralLabel,
                'onDocuments' => $type->onDocuments,
            ];
        }

        return $recordTypes;
    }

    /**
     * The fields of a record type in layout order, archived ones included.
     *
     * @return list<array{id: int, key: string, label: string, type: string, config: array<string, mixed>, options: list<array{value: string, label: string, colour: string|null, archived: bool}>, isRequired: bool, helpText: string|null, group: string|null, showOnDocuments: bool, isArchived: bool}>
     */
    public function fieldsOf(string $entity): array
    {
        return array_values($this->customFields->definitions($entity, withArchived: true)->map(fn (CustomField $field): array => [
            'id' => $field->id,
            'key' => $field->key,
            'label' => $field->label,
            'type' => $field->type,
            'config' => $field->config ?? [],
            'options' => array_map(fn (array $option): array => [
                'value' => $option['value'],
                'label' => $option['label'],
                'colour' => $option['colour'] ?? null,
                'archived' => $option['archived'] ?? false,
            ], $field->options ?? []),
            'isRequired' => $field->is_required,
            'helpText' => $field->help_text,
            'group' => $field->group,
            'showOnDocuments' => $field->show_on_documents,
            'isArchived' => $field->isArchived(),
        ])->all());
    }

    /**
     * @return list<array{key: string, label: string, input: string, usesOptions: bool, settings: list<string>}>
     */
    public function fieldTypes(): array
    {
        $types = [];

        foreach ($this->types->all() as $key => $type) {
            $types[] = [
                'key' => $key,
                'label' => $type->label(),
                'input' => $type->input(),
                'usesOptions' => $type->usesOptions(),
                'settings' => $this->types->settingsOf($key),
            ];
        }

        return $types;
    }
}
