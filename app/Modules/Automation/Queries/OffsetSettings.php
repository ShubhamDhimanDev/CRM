<?php

namespace App\Modules\Automation\Queries;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;

/**
 * Reads the value of a timed step's offset that refers to a setting
 * (DES-0008 N7), for example `{"setting": "leads.escalation.minutes"}`, so
 * a timing kept on a module's settings page stays its single source.
 *
 * The reference is `<group key>.<field>`: the group is a settings group
 * that a module registered as an admin settings section, and the field is
 * one of its top-level values, a whole number of zero or more. The value is
 * read when a step is planned, and the step is skipped when it is above
 * `OffsetUnit::maxValue()`; steps already planned keep their time.
 */
class OffsetSettings
{
    public function __construct(
        private readonly SettingsSectionRegistry $sections,
        private readonly Settings $settings,
    ) {}

    /**
     * Whether the reference names a field of a registered settings group
     * that holds a whole number, judged by the field's default.
     */
    public function isWholeNumber(string $reference): bool
    {
        [$group, $field] = $this->split($reference);
        $class = $group === null ? null : $this->sections->get($group)?->settingsClass;

        return $class !== null && is_int($class::defaults()[(string) $field] ?? null);
    }

    /**
     * The setting's current value, or null when the reference is unknown
     * or the value is not a whole number of zero or more.
     */
    public function value(string $reference): ?int
    {
        [$group, $field] = $this->split($reference);
        $class = $group === null ? null : $this->sections->get($group)?->settingsClass;

        if ($class === null || $field === null) {
            return null;
        }

        $value = $this->settings->get($class)->toArray()[$field] ?? null;

        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= 0 ? $value : null;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function split(string $reference): array
    {
        $position = strrpos($reference, '.');

        if ($position === false || $position === 0 || $position === strlen($reference) - 1) {
            return [null, null];
        }

        return [substr($reference, 0, $position), substr($reference, $position + 1)];
    }
}
