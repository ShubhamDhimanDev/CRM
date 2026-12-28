<?php

namespace App\Modules\Assistant\Queries;

use App\Models\User;
use App\Modules\Assistant\Contracts\AdminActionRegistry;
use App\Modules\Assistant\Data\AdminAction;
use App\Modules\Assistant\Enums\ActionKind;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\SettingsSection;
use Illuminate\Routing\Router;

/**
 * The actions worth offering to a user: those whose module is on and
 * whose permission they hold. It only shortens the list; the route decides
 * again when an action runs, also about the record.
 */
class AvailableActions
{
    public function __construct(
        private readonly AdminActionRegistry $actions,
        private readonly SettingsSectionRegistry $sections,
        private readonly ModuleRegistry $modules,
        private readonly Router $router,
        private readonly RecordVisibility $visibility,
    ) {}

    /**
     * @return list<AdminAction>
     */
    public function handle(User $user): array
    {
        return array_values(array_filter(
            $this->actions->all(),
            fn (AdminAction $action): bool => $this->isOpenTo($user, $action),
        ));
    }

    /**
     * The settings sections the generic settings actions work on.
     *
     * @return list<SettingsSection>
     */
    public function sections(User $user): array
    {
        return array_values(array_filter(
            $this->sections->forUser($user),
            fn (SettingsSection $section): bool => $section->settingsClass !== null,
        ));
    }

    /**
     * The kind of an action for these parameters: saving a section that asks
     * for the password on its page, such as the bank details, is sensitive.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function kindOf(AdminAction $action, array $parameters): ActionKind
    {
        if ($action->route !== 'admin.settings.update') {
            return $action->kind;
        }

        $section = $this->sections->findBySlugs(
            is_string($parameters['module'] ?? null) ? $parameters['module'] : '',
            is_string($parameters['section'] ?? null) ? $parameters['section'] : '',
        );

        return $section?->confirmsPassword === true ? ActionKind::Sensitive : $action->kind;
    }

    /**
     * The names of the parameters an action needs; optional ones end in "?".
     *
     * @return list<string>
     */
    public function parametersOf(AdminAction $action): array
    {
        $route = $this->router->getRoutes()->getByName($action->route);

        if ($route === null) {
            return [];
        }

        return array_map(
            fn (string $name): string => str_contains($route->uri(), '{'.$name.'?}') ? $name.'?' : $name,
            array_values($route->parameterNames()),
        );
    }

    private function isOpenTo(User $user, AdminAction $action): bool
    {
        $route = $this->router->getRoutes()->getByName($action->route);

        if ($route === null) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            [$name, $argument] = explode(':', $middleware, 2) + [1 => ''];

            if (($name === 'module' && ! $this->modules->isEnabled($argument)) || ($name === 'can' && ! $user->can($argument))) {
                return false;
            }
        }

        return $action->permissions === []
            || array_any($action->permissions, fn (string $permission): bool => $this->visibility->permits($user, $permission));
    }
}
