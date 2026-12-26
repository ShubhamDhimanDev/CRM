<?php

namespace App\Modules\Leads\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `leads.escalation` (DES-0007 "Settings groups", #26): after how many
 * minutes without contact a new lead is escalated to the team's managers, and
 * whether it then goes to somebody else.
 */
final class LeadEscalationSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int MINUTES_DEFAULT = 15;

    /**
     * One week.
     */
    public const int MINUTES_MAX = 10080;

    public function __construct(
        public readonly bool $enabled,
        public readonly int $minutes,
        public readonly bool $reassign,
    ) {}

    public static function group(): string
    {
        return 'leads.escalation';
    }

    public static function defaults(): array
    {
        return ['enabled' => true, 'minutes' => self::MINUTES_DEFAULT, 'reassign' => false];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'minutes' => ['required', 'integer', 'between:1,'.self::MINUTES_MAX],
            'reassign' => ['required', 'boolean'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $minutes = self::intValue($values['minutes'], self::MINUTES_DEFAULT);

        return new self(
            self::boolValue($values['enabled'], true),
            $minutes >= 1 && $minutes <= self::MINUTES_MAX ? $minutes : self::MINUTES_DEFAULT,
            self::boolValue($values['reassign'], false),
        );
    }

    public function toArray(): array
    {
        return ['enabled' => $this->enabled, 'minutes' => $this->minutes, 'reassign' => $this->reassign];
    }
}
