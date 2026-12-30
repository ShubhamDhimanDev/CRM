<?php

namespace App\Modules\Leads\Data\Settings;

use App\Modules\Leads\Enums\SourceType;
use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;
use Illuminate\Validation\Rule;

/**
 * Group `leads.capture` (DES-0007 "Settings groups"): for how many hours a
 * repeat lead of the same contact is added to their open deal instead of
 * creating another (K9; default 24, 0 always creates a deal), the source of
 * leads entered by hand (null: the `manual` source), and for how many days
 * after their last deal a customer's chat message is no new enquiry (DES-0036).
 */
final class LeadCaptureSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int DEDUPE_WINDOW_DEFAULT = 24;

    public const int DEDUPE_WINDOW_MAX = 720;

    public const int CHAT_QUIET_DAYS_DEFAULT = 30;

    public const int CHAT_QUIET_DAYS_MAX = 365;

    public function __construct(
        public readonly int $dedupe_window_hours,
        public readonly ?int $manual_source_id,
        public readonly int $chat_quiet_days,
    ) {}

    public static function group(): string
    {
        return 'leads.capture';
    }

    public static function defaults(): array
    {
        return ['dedupe_window_hours' => self::DEDUPE_WINDOW_DEFAULT, 'manual_source_id' => null, 'chat_quiet_days' => self::CHAT_QUIET_DAYS_DEFAULT];
    }

    public static function rules(): array
    {
        return [
            'dedupe_window_hours' => ['required', 'integer', 'between:0,'.self::DEDUPE_WINDOW_MAX],
            'manual_source_id' => ['nullable', 'integer', Rule::exists('lead_sources', 'id')->where('type', SourceType::Manual->value)],
            'chat_quiet_days' => ['required', 'integer', 'between:0,'.self::CHAT_QUIET_DAYS_MAX],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $hours = self::intValue($values['dedupe_window_hours'], self::DEDUPE_WINDOW_DEFAULT);
        $quietDays = self::intValue($values['chat_quiet_days'], self::CHAT_QUIET_DAYS_DEFAULT);
        $sourceId = self::intValue($values['manual_source_id'], 0);

        return new self(
            $hours >= 0 && $hours <= self::DEDUPE_WINDOW_MAX ? $hours : self::DEDUPE_WINDOW_DEFAULT,
            $sourceId > 0 ? $sourceId : null,
            $quietDays >= 0 && $quietDays <= self::CHAT_QUIET_DAYS_MAX ? $quietDays : self::CHAT_QUIET_DAYS_DEFAULT,
        );
    }

    public function toArray(): array
    {
        return ['dedupe_window_hours' => $this->dedupe_window_hours, 'manual_source_id' => $this->manual_source_id, 'chat_quiet_days' => $this->chat_quiet_days];
    }
}
