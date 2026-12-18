<?php

namespace App\Modules\Platform\Data;

/**
 * The editable values of a custom field definition, for
 * `Actions\CreateCustomField` and `Actions\UpdateCustomField` (DES-0005).
 *
 * `entity`, `key` and `type` are fixed once the field exists; the update
 * Action refuses a change to any of them.
 */
final readonly class CustomFieldData
{
    /**
     * @param  string  $entity  A record type alias with custom fields, for example `pipelines.deal`
     * @param  string  $key  Lower-case slug `[a-z][a-z0-9_]*`, at most 64 characters, unique per entity
     * @param  string  $label  At most 100 characters
     * @param  string  $type  A registered custom field type key, for example `select`
     * @param  array<string, mixed>|null  $config  Type settings, for example `['max_length' => 50]`
     * @param  list<array{value: string, label: string, colour?: string|null, archived?: bool}>|null  $options  Select types only
     * @param  string|null  $helpText  At most 255 characters
     * @param  string|null  $group  Layout section label, at most 100 characters
     */
    public function __construct(
        public string $entity,
        public string $key,
        public string $label,
        public string $type,
        public ?array $config = null,
        public ?array $options = null,
        public bool $isRequired = false,
        public ?string $helpText = null,
        public ?string $group = null,
        public bool $showOnDocuments = false,
    ) {}

    /**
     * The values as stored on the field.
     *
     * @return array{entity: string, key: string, label: string, type: string, config: array<string, mixed>|null, options: list<array{value: string, label: string, colour?: string|null, archived?: bool}>|null, is_required: bool, help_text: string|null, group: string|null, show_on_documents: bool}
     */
    public function toArray(): array
    {
        return [
            'entity' => $this->entity,
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'config' => $this->config === [] ? null : $this->config,
            'options' => $this->options === [] ? null : $this->options,
            'is_required' => $this->isRequired,
            'help_text' => $this->helpText,
            'group' => $this->group,
            'show_on_documents' => $this->showOnDocuments,
        ];
    }
}
