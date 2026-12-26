<?php

namespace App\Modules\Activities\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `activities.agenda` (DES-0007 "Settings groups", #30): whether users
 * get an email with their tasks each business day, and when, in the install
 * timezone.
 */
final class AgendaSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    private const string SEND_AT_DEFAULT = '07:00';

    public function __construct(
        public readonly bool $enabled,
        public readonly string $send_at,
    ) {}

    public static function group(): string
    {
        return 'activities.agenda';
    }

    public static function defaults(): array
    {
        return ['enabled' => true, 'send_at' => self::SEND_AT_DEFAULT];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'send_at' => ['required', 'string', 'regex:'.self::TIME],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $sendAt = self::stringValue($values['send_at'], self::SEND_AT_DEFAULT);

        return new self(
            self::boolValue($values['enabled'], true),
            preg_match(self::TIME, $sendAt) === 1 ? $sendAt : self::SEND_AT_DEFAULT,
        );
    }

    public function toArray(): array
    {
        return ['enabled' => $this->enabled, 'send_at' => $this->send_at];
    }
}
