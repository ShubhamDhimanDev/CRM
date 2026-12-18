<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Ledger;

use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `ledger.posting`: a settings group owned by the fixture Ledger
 * module, for admin sections of an optional module.
 */
final class LedgerSettings implements SettingsGroup
{
    public function __construct(public readonly int $lock_after_days) {}

    public static function group(): string
    {
        return 'ledger.posting';
    }

    public static function defaults(): array
    {
        return ['lock_after_days' => 30];
    }

    public static function rules(): array
    {
        return ['lock_after_days' => ['required', 'integer', 'between:1,365']];
    }

    public static function fromArray(array $values): static
    {
        $days = $values['lock_after_days'] ?? 30;

        return new self(is_int($days) ? $days : 30);
    }

    public function toArray(): array
    {
        return ['lock_after_days' => $this->lock_after_days];
    }
}
