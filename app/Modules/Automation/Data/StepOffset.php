<?php

namespace App\Modules\Automation\Data;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Enums\OffsetDirection;
use App\Modules\Automation\Enums\OffsetUnit;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use ValueError;

/**
 * When a timed rule step runs relative to its anchor (DES-0008 N6, N7,
 * "Offsets, timezone and business days"), stored on the step as
 * `{value, unit, direction, anchor, at, business_days}`:
 *
 * ```json
 * { "value": 3, "unit": "days", "direction": "after", "anchor": "invoice.due_on", "at": "09:00", "business_days": true }
 * { "value": { "setting": "leads.escalation.minutes" }, "unit": "minutes", "direction": "after", "anchor": "trigger" }
 * ```
 *
 * Minutes and hours are elapsed time on the UTC instant; days and weeks
 * are calendar arithmetic on the local date that keeps the local
 * wall-clock time (or `at`), so "3 days after at 09:00" stays 09:00 across
 * a DST change. Offsets are data, never code: `SaveAutomationRule`
 * validates them and stores the normalised form of `toArray()`.
 */
final readonly class StepOffset
{
    /**
     * The anchor that means "when the trigger fired".
     */
    public const string TRIGGER_ANCHOR = 'trigger';

    /**
     * @param  int|null  $amount  The literal value; null when the value comes from a setting
     * @param  string|null  $setting  The setting the value comes from, `<group key>.<field>`, for example `leads.escalation.minutes`
     * @param  string  $anchor  `trigger` or an anchor the trigger declares, for example `booking.starts_at`
     * @param  string|null  $at  The local time of day (`HH:MM`) applied after the day arithmetic; days and weeks only
     * @param  bool  $businessDays  Count only business days; days only
     */
    public function __construct(
        public ?int $amount,
        public ?string $setting,
        public OffsetUnit $unit,
        public OffsetDirection $direction,
        public string $anchor = self::TRIGGER_ANCHOR,
        public ?string $at = null,
        public bool $businessDays = false,
    ) {
        if (($amount === null) === ($setting === null)) {
            throw new InvalidArgumentException('A step offset has either a value or a setting reference.');
        }
    }

    /**
     * Reads a validated offset as stored on a step.
     *
     * @param  array<string, mixed>  $offset
     *
     * @throws InvalidArgumentException when the offset has no value
     * @throws ValueError when the unit or direction is unknown
     */
    public static function fromArray(array $offset): self
    {
        $value = $offset['value'] ?? null;
        $setting = is_array($value) && is_string($value['setting'] ?? null) ? $value['setting'] : null;
        $anchor = $offset['anchor'] ?? self::TRIGGER_ANCHOR;
        $at = $offset['at'] ?? null;

        return new self(
            amount: is_int($value) ? $value : null,
            setting: $setting,
            unit: OffsetUnit::from(is_string($offset['unit'] ?? null) ? $offset['unit'] : ''),
            direction: OffsetDirection::from(is_string($offset['direction'] ?? null) ? $offset['direction'] : ''),
            anchor: is_string($anchor) ? $anchor : self::TRIGGER_ANCHOR,
            at: is_string($at) ? $at : null,
            businessDays: ($offset['business_days'] ?? false) === true,
        );
    }

    /**
     * The stored form.
     *
     * @return array{value: int|array{setting: string}, unit: string, direction: string, anchor: string, at: string|null, business_days: bool}
     */
    public function toArray(): array
    {
        return [
            'value' => $this->amount ?? ['setting' => (string) $this->setting],
            'unit' => $this->unit->value,
            'direction' => $this->direction->value,
            'anchor' => $this->anchor,
            'at' => $this->at,
            'business_days' => $this->businessDays,
        ];
    }

    /**
     * Whether the step is relative to the trigger time rather than a declared anchor.
     */
    public function isAnchoredOnTrigger(): bool
    {
        return $this->anchor === self::TRIGGER_ANCHOR;
    }

    /**
     * The UTC time the step is due.
     *
     * @param  CarbonImmutable  $anchorTime  The anchor's instant
     * @param  int  $value  The offset value: the literal amount, or the setting's value
     */
    public function dueAt(CarbonImmutable $anchorTime, int $value, Clock $clock): CarbonImmutable
    {
        $signed = $value * $this->direction->sign();
        $anchor = $anchorTime->utc();

        return match ($this->unit) {
            OffsetUnit::Minutes => $anchor->addMinutes($signed),
            OffsetUnit::Hours => $anchor->addHours($signed),
            OffsetUnit::Days, OffsetUnit::Weeks => $this->calendarDueAt($anchor, $this->unit === OffsetUnit::Weeks ? $signed * 7 : $signed, $clock),
        };
    }

    private function calendarDueAt(CarbonImmutable $anchor, int $days, Clock $clock): CarbonImmutable
    {
        $local = $clock->toLocal($anchor);
        $date = $this->businessDays && $this->unit === OffsetUnit::Days
            ? $clock->addBusinessDays($local, $days)
            : $clock->addDays($local, $days);

        return $clock->atLocalTime($date, $this->at ?? $local->format('H:i:s'));
    }
}
