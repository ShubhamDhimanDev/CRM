<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `platform.backups` (TASK-0201): whether the backups are also copied to
 * the connected storage. On unless switched off, because whoever connects a
 * storage wants it used; without one it changes nothing.
 */
final class BackupSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public function __construct(public readonly bool $copy_off_server) {}

    public static function group(): string
    {
        return 'platform.backups';
    }

    public static function defaults(): array
    {
        return ['copy_off_server' => true];
    }

    public static function rules(): array
    {
        return ['copy_off_server' => ['required', 'boolean']];
    }

    public static function fromArray(array $values): static
    {
        return new self(self::boolValue($values['copy_off_server'] ?? null, true));
    }

    public function toArray(): array
    {
        return ['copy_off_server' => $this->copy_off_server];
    }
}
