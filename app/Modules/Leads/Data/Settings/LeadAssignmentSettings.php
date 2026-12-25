<?php

namespace App\Modules\Leads\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `leads.assignment` (DES-0007 "Settings groups"): who gets a lead
 * that no assignment rule matches. A team without an owner is its
 * unassigned queue; with neither, the lead stays unassigned.
 */
final class LeadAssignmentSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public function __construct(
        public readonly ?int $default_owner_id,
        public readonly ?int $default_team_id,
    ) {}

    public static function group(): string
    {
        return 'leads.assignment';
    }

    public static function defaults(): array
    {
        return ['default_owner_id' => null, 'default_team_id' => null];
    }

    public static function rules(): array
    {
        return [
            'default_owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'default_team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $ownerId = self::intValue($values['default_owner_id'] ?? null, 0);
        $teamId = self::intValue($values['default_team_id'] ?? null, 0);

        return new self($ownerId > 0 ? $ownerId : null, $teamId > 0 ? $teamId : null);
    }

    public function toArray(): array
    {
        return ['default_owner_id' => $this->default_owner_id, 'default_team_id' => $this->default_team_id];
    }
}
