<?php

namespace App\Modules\Activities\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `activities.phone` (DES-0034, #13): who answers calls to the business
 * number, and what a caller hears when nobody does. All numbers ring at once.
 */
final class PhoneSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    private const string E164 = '/^\+[1-9]\d{6,14}$/';

    public const int NUMBERS_MAX = 5;

    /**
     * Longer than this a phone's own voicemail answers.
     */
    private const int RING_DEFAULT = 20;

    private const string MISSED_MESSAGE = 'Sorry, we cannot take your call right now. We will call you back as soon as we can.';

    /**
     * @param  list<string>  $forward_to  In E.164 form
     */
    public function __construct(
        public readonly array $forward_to,
        public readonly int $ring_seconds,
        public readonly string $missed_message,
    ) {}

    public static function group(): string
    {
        return 'activities.phone';
    }

    public static function defaults(): array
    {
        return ['forward_to' => [], 'ring_seconds' => self::RING_DEFAULT, 'missed_message' => self::MISSED_MESSAGE];
    }

    public static function rules(): array
    {
        return [
            'forward_to' => ['present', 'array', 'max:'.self::NUMBERS_MAX],
            'forward_to.*' => ['required', 'string', 'distinct', 'regex:'.self::E164],
            'ring_seconds' => ['required', 'integer', 'min:5', 'max:60'],
            'missed_message' => ['required', 'string', 'max:300'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $numbers = is_array($values['forward_to']) ? $values['forward_to'] : [];

        return new self(
            array_values(array_filter($numbers, fn (mixed $number): bool => is_string($number) && preg_match(self::E164, $number) === 1)),
            max(5, min(60, is_numeric($values['ring_seconds']) ? (int) $values['ring_seconds'] : self::RING_DEFAULT)),
            self::stringValue($values['missed_message'], self::MISSED_MESSAGE),
        );
    }

    public function toArray(): array
    {
        return ['forward_to' => $this->forward_to, 'ring_seconds' => $this->ring_seconds, 'missed_message' => $this->missed_message];
    }
}
