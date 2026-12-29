<?php

namespace App\Modules\Communications\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `communications.follow_up` (DES-0025): where customers write a review
 * (#57), after how many days one is asked for another, and whether the CRM
 * notes that an email was opened (#55).
 */
final class FollowUpSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int REVIEW_URL_MAX = 500;

    public const int REVIEW_INTERVAL_DEFAULT = 180;

    /**
     * Ten years.
     */
    public const int REVIEW_INTERVAL_MAX = 3650;

    /**
     * @param  string|null  $review_url  Null asks nobody for a review
     * @param  int  $review_interval_days  0 asks after every job
     */
    public function __construct(
        public readonly ?string $review_url,
        public readonly int $review_interval_days,
        public readonly bool $track_opens,
    ) {}

    public static function group(): string
    {
        return 'communications.follow_up';
    }

    public static function defaults(): array
    {
        return ['review_url' => null, 'review_interval_days' => self::REVIEW_INTERVAL_DEFAULT, 'track_opens' => true];
    }

    public static function rules(): array
    {
        return [
            'review_url' => ['nullable', 'string', 'url:https', 'max:'.self::REVIEW_URL_MAX],
            'review_interval_days' => ['required', 'integer', 'between:0,'.self::REVIEW_INTERVAL_MAX],
            'track_opens' => ['required', 'boolean'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $days = self::intValue($values['review_interval_days'], self::REVIEW_INTERVAL_DEFAULT);

        return new self(
            self::nullableString($values['review_url']),
            $days >= 0 && $days <= self::REVIEW_INTERVAL_MAX ? $days : self::REVIEW_INTERVAL_DEFAULT,
            self::boolValue($values['track_opens'], true),
        );
    }

    public function toArray(): array
    {
        return ['review_url' => $this->review_url, 'review_interval_days' => $this->review_interval_days, 'track_opens' => $this->track_opens];
    }
}
