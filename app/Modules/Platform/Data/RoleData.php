<?php

namespace App\Modules\Platform\Data;

/**
 * The editable fields of a role, for `Actions\CreateRole` and `Actions\UpdateRole`.
 */
final readonly class RoleData
{
    /**
     * @param  string  $name  The role key: lower-case snake_case, unique, for example `sales_lead`
     * @param  string  $label  The display name, at most 100 characters
     * @param  string|null  $description  At most 255 characters
     */
    public function __construct(
        public string $name,
        public string $label,
        public ?string $description = null,
    ) {}

    /**
     * The values as stored on the role.
     *
     * @return array{name: string, label: string, description: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'description' => $this->description,
        ];
    }
}
