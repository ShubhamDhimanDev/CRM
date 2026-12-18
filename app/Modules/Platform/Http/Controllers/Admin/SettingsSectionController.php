<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Http\Middleware\ResolveSettingsSection;
use App\Modules\Platform\Http\Requests\Admin\UpdateSettingsSectionRequest;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * The one controller of every settings-backed admin section (DES-0002 S9):
 * the section comes from the registry through `ResolveSettingsSection`,
 * which also returns 404/403 and asks for the password where the section
 * needs it; saving goes through `UpdateSettings` (validation, guard, audit).
 */
class SettingsSectionController extends Controller
{
    /**
     * Shows the section's page with the group's current values, plus the
     * extra props the section declares.
     */
    public function edit(Request $request, Settings $settings, Container $container): Response
    {
        $section = ResolveSettingsSection::sectionOf($request);
        $group = $section->settingsClass ?? throw new LogicException("Settings section [{$section->key}] has no settings class.");

        $extraProps = $section->props === null ? [] : $container->call($section->props);

        return Inertia::render($section->page, [
            ...(is_array($extraProps) ? $extraProps : []),
            'section' => $section->toPageProps(),
            'values' => $settings->get($group)->toArray(),
        ]);
    }

    /**
     * Saves the submitted fields and returns to the page with a success toast
     * (or the toast the section's `afterSave` returns); validation and guard
     * errors return to the page keyed by field.
     */
    public function update(UpdateSettingsSectionRequest $request, UpdateSettings $updateSettings, Container $container): RedirectResponse
    {
        $section = ResolveSettingsSection::sectionOf($request);
        $group = $section->settingsClass ?? throw new LogicException("Settings section [{$section->key}] has no settings class.");
        $user = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $saved = $updateSettings->handle($user instanceof User ? $user : null, $group, $validated);
        $toast = $section->afterSave === null ? null : $container->call($section->afterSave, ['saved' => $saved]);

        Inertia::flash('toast', is_array($toast) ? $toast : ['type' => 'success', 'message' => __(':section settings saved.', ['section' => $section->label])]);

        return to_route('admin.settings.edit', $section->routeParameters());
    }
}
