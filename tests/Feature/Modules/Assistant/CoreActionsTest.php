<?php

use App\Modules\Assistant\Contracts\AdminActionRegistry;
use App\Modules\Assistant\Enums\ActionKind;
use App\Modules\Assistant\Mcp\CoreActions;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/** @return list<string> */
function adminRouteNames(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => $route->uri() === 'admin' || str_starts_with($route->uri(), 'admin/'))
        ->map(fn (RoutingRoute $route): string => (string) $route->getName())
        ->sort()->values()->all();
}

test('every admin route is an action or left out on purpose', function () {
    $listed = [...array_keys(app(AdminActionRegistry::class)->all()), ...array_keys(CoreActions::LEFT_OUT)];
    sort($listed);

    expect($listed)->toBe(adminRouteNames());
});

test('an action that reads never changes anything', function () {
    foreach (app(AdminActionRegistry::class)->all() as $name => $action) {
        $isGet = in_array('GET', Route::getRoutes()->getByName($name)->methods(), true);

        // The preview of a template is a POST that saves nothing.
        expect($action->kind === ActionKind::Read)->toBe($isGet || $name === 'communications.templates.preview', $name);
    }
});

test('deleting is always a sensitive action', function () {
    foreach (app(AdminActionRegistry::class)->all() as $name => $action) {
        if (in_array('DELETE', Route::getRoutes()->getByName($name)->methods(), true)) {
            expect($action->kind)->toBe(ActionKind::Sensitive, $name);
        }
    }
});
