<?php

namespace App\Modules\Scheduling\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `scheduling.technician_digest` (DES-0010): whether technicians get
 * the list of their jobs on the day before, and when, in the install
 * timezone.
 */
final class TechnicianDigestSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    private const string SEND_AT_DEFAULT = '17:00';

    public function __construct(
        public readonly bool $enabled,
        public readonly string $send_at,
    ) {}

    public static function group(): string
    {
        return 'scheduling.technician_digest';
    }

    public static function defaults(): array
    {
        return ['enabled' => true, 'send_at' => self::SEND_AT_DEFAULT];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'send_at' => ['required', 'date_format:H:i'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $sendAt = self::stringValue($values['send_at'], self::SEND_AT_DEFAULT);

        return new self(
            self::boolValue($values['enabled'], true),
            preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $sendAt) === 1 ? $sendAt : self::SEND_AT_DEFAULT,
        );
    }

    public function toArray(): array
    {
        return ['enabled' => $this->enabled, 'send_at' => $this->send_at];
    }
}
