<?php

namespace App\Modules\Leads\Data\Settings;

use App\Modules\Leads\Enums\SourceType;
use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;
use Illuminate\Validation\Rule;

/**
 * Group `leads.capture` (DES-0007 "Settings groups"): for how many hours a
 * repeat lead of the same contact is added to their open deal instead of
 * creating another (K9; default 24, 0 always creates a deal), and the
 * source of leads entered by hand (null: the `manual` source).
 */
final class LeadCaptureSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int DEDUPE_WINDOW_DEFAULT = 24;

    public const int DEDUPE_WINDOW_MAX = 720;

    public function __construct(
        public readonly int $dedupe_window_hours,
        public readonly ?int $manual_source_id,
    ) {}

    public static function group(): string
    {
        return 'leads.capture';
    }

    public static function defaults(): array
    {
        return ['dedupe_window_hours' => self::DEDUPE_WINDOW_DEFAULT, 'manual_source_id' => null];
    }

    public static function rules(): array
    {
        return [
            'dedupe_window_hours' => ['required', 'integer', 'between:0,'.self::DEDUPE_WINDOW_MAX],
            'manual_source_id' => ['nullable', 'integer', Rule::exists('lead_sources', 'id')->where('type', SourceType::Manual->value)],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $hours = self::intValue($values['dedupe_window_hours'], self::DEDUPE_WINDOW_DEFAULT);
        $sourceId = self::intValue($values['manual_source_id'], 0);

        return new self(
            $hours >= 0 && $hours <= self::DEDUPE_WINDOW_MAX ? $hours : self::DEDUPE_WINDOW_DEFAULT,
            $sourceId > 0 ? $sourceId : null,
        );
    }

    public function toArray(): array
    {
        return ['dedupe_window_hours' => $this->dedupe_window_hours, 'manual_source_id' => $this->manual_source_id];
    }
}
