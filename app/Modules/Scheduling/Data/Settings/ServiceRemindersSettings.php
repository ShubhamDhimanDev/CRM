<?php

namespace App\Modules\Scheduling\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `scheduling.service_reminders` (DES-0028): when the next service is
 * due after a job, when the customer gets an email about it and when a
 * colleague is asked to call.
 */
final class ServiceRemindersSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int MONTHS_MAX = 60;

    public const int DAYS_MAX = 60;

    private const string SEND_AT_DEFAULT = '10:00';

    /**
     * @param  bool  $enabled  Whether a finished job plans the next service
     * @param  string|null  $vehicle_field  The custom field of deals that tells the vehicles of a private customer apart, such as the registration
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly int $months,
        public readonly ?string $vehicle_field,
        public readonly int $email_days_before,
        public readonly int $call_days_after,
        public readonly string $send_at,
    ) {}

    public static function group(): string
    {
        return 'scheduling.service_reminders';
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'months' => 6,
            'vehicle_field' => null,
            'email_days_before' => 14,
            'call_days_after' => 7,
            'send_at' => self::SEND_AT_DEFAULT,
        ];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'months' => ['required', 'integer', 'between:1,'.self::MONTHS_MAX],
            'vehicle_field' => ['nullable', 'string', 'max:64'],
            'email_days_before' => ['required', 'integer', 'between:0,'.self::DAYS_MAX],
            'call_days_after' => ['required', 'integer', 'between:0,'.self::DAYS_MAX],
            'send_at' => ['required', 'date_format:H:i'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $sendAt = self::stringValue($values['send_at'], self::SEND_AT_DEFAULT);

        return new self(
            enabled: self::boolValue($values['enabled'], false),
            months: self::intValue($values['months'], 6),
            vehicle_field: self::nullableString($values['vehicle_field']),
            email_days_before: self::intValue($values['email_days_before'], 14),
            call_days_after: self::intValue($values['call_days_after'], 7),
            send_at: preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $sendAt) === 1 ? $sendAt : self::SEND_AT_DEFAULT,
        );
    }

    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'months' => $this->months,
            'vehicle_field' => $this->vehicle_field,
            'email_days_before' => $this->email_days_before,
            'call_days_after' => $this->call_days_after,
            'send_at' => $this->send_at,
        ];
    }
}
