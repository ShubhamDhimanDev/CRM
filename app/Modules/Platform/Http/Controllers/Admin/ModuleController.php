<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Http\Requests\Admin\UpdateModuleStateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The modules page (DES-0002 "Modules page", `/admin/platform/modules`):
 * every registered module with its state and dependencies, and the switch
 * that turns an optional module on or off through `SetModuleEnabled`. The
 * routes authorise `platform.module.update`.
 */
class ModuleController extends Controller
{
    /**
     * Lists the modules; `blockedReason` says why a module's switch cannot
     * be flipped right now (core module, or a hard dependency rule).
     */
    public function index(ModuleRegistry $modules): Response
    {
        $list = [];

        foreach ($modules->all() as $key => $definition) {
            $enabled = $modules->isEnabled($key);
            $dependencies = [];

            foreach ($definition::dependencies() as $dependency => $kind) {
                $dependencies[] = ['key' => $dependency, 'label' => $modules->label($dependency), 'kind' => $kind->value];
            }

            $list[] = [
                'key' => $key,
                'label' => $definition::label(),
                'description' => $definition::description(),
                'icon' => $definition::icon(),
                'isCore' => $definition::isCore(),
                'enabled' => $enabled,
                'dependencies' => $dependencies,
                'blockedReason' => $modules->refusalFor($key, ! $enabled),
            ];
        }

        return Inertia::render('platform/admin/modules', [
            'modules' => $list,
        ]);
    }

    /**
     * Switches a module; a refused switch returns to the page with the
     * reason under the `module` key.
     */
    public function update(UpdateModuleStateRequest $request, ModuleRegistry $modules, SetModuleEnabled $setModuleEnabled, string $module): RedirectResponse
    {
        abort_unless($modules->has($module), 404);

        $user = $request->user();
        $enabled = $request->boolean('enabled');
        $changed = $setModuleEnabled->handle($user instanceof User ? $user : null, $module, $enabled);

        if ($changed) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $enabled
                ? __(':module switched on.', ['module' => $modules->label($module)])
                : __(':module switched off.', ['module' => $modules->label($module)])]);
        }

        return to_route('platform.modules.index');
    }
}
