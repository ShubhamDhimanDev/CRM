<?php

namespace App\Modules\Platform\Contracts;

use Illuminate\Validation\ValidationException;

/**
 * Optional for a `SettingsGroup` whose rules compare the stored values with
 * the new ones (DES-0002 amendment 2026-12-14, P4).
 *
 * `Actions\UpdateSettings` calls it after `rules()` pass, inside the
 * transaction that locks the group's row, so no other save can slip in
 * between the check and the write.
 */
interface GuardsSettingsChanges
{
    /**
     * Refuses a change by throwing a validation error keyed by field path.
     *
     * @param  array<string, mixed>  $before  The current values (stored values merged over the defaults)
     * @param  array<string, mixed>  $after  The validated, normalised values about to be saved
     *
     * @throws ValidationException
     */
    public static function guardChanges(array $before, array $after): void;
}
