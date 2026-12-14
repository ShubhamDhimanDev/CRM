<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Events\ModuleDisabled;
use App\Modules\Platform\Events\ModuleEnabled;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Switches a module on or off for the install (DES-0002 "Modules page",
 * ADR-0009 sections 5 and 6).
 *
 * The rules are checked against the module states read from the locked
 * `platform.modules` row (through `UpdateSettings`), so two admins switching
 * modules at the same time cannot overwrite each other's change or slip
 * past a dependency check:
 *
 * 1. refuses an unknown module and switching off a core module (a core
 *    module is always on, so switching it on changes nothing);
 * 2. on disable, refuses while enabled modules depend on it hard; on
 *    enable, refuses while one of its hard dependencies is disabled.
 *    Guarded and event dependents never block (DES-0001 D6): a guarded
 *    dependent checks `ModuleRegistry::isEnabled()` before each use, and an
 *    event dependent simply receives no more events;
 * 3. saves the new state through `UpdateSettings`, which runs the same
 *    rules again in `ModuleSettings::guardChanges()` and records the audit
 *    entry `platform.setting.updated` with the states before and after;
 * 4. after commit, dispatches `ModuleEnabled` / `ModuleDisabled` and bumps
 *    the authorization version (`RefreshAuthorization`), so the shared
 *    permission names and spatie's cache refresh on the next request and in
 *    every worker.
 *
 * Switching a module to the state it already has writes nothing. The caller
 * authorises `platform.module.update`.
 */
class SetModuleEnabled
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly UpdateSettings $updateSettings,
        private readonly RefreshAuthorization $refreshAuthorization,
    ) {}

    /**
     * @param  User|null  $actor  Null when switched by `crm:install` or a pack
     * @return bool Whether the state changed
     *
     * @throws ValidationException keyed `module` when the switch breaks a module rule
     */
    public function handle(?User $actor, string $module, bool $enabled): bool
    {
        $changed = false;

        $this->updateSettings->handle($actor, ModuleSettings::class, function (ModuleSettings $current) use ($module, $enabled, &$changed): array {
            $changed = false;

            if ($this->modules->has($module) && $this->modules->isEnabledIn($module, $current->states) === $enabled) {
                return [];
            }

            $refusal = $this->modules->refusalFor($module, $enabled, $current->states);

            if ($refusal !== null) {
                throw ValidationException::withMessages(['module' => $refusal]);
            }

            $changed = true;

            return ['states' => [...$current->states, $module => $enabled]];
        });

        if (! $changed) {
            return false;
        }

        $this->refreshAuthorization->handle();

        DB::afterCommit(fn () => $enabled
            ? ModuleEnabled::dispatch($module, $actor?->id)
            : ModuleDisabled::dispatch($module, $actor?->id));

        return true;
    }
}
