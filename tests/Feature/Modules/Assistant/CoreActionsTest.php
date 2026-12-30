<?php

use App\Modules\Assistant\Contracts\AdminActionRegistry;
use App\Modules\Assistant\Enums\ActionKind;
use App\Modules\Assistant\Mcp\CoreActions;
use App\Modules\Assistant\Mcp\RecordActions;
use App\Modules\Platform\Contracts\PermissionRegistry;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

const HOW_TO_ADD = 'See docs/guides/add-an-action-for-claude.md.';

/** POST routes that work something out and save nothing. */
const READS_BY_POST = ['communications.templates.preview', 'leads.email-sequences.preview', 'communications.campaigns.preview', 'communications.campaigns.audience', 'quotes.calculate', 'invoices.calculate', 'credit-notes.calculate', 'catalogue.price-changes.preview'];

/**
 * The named routes of the CRM itself for signed-in people.
 *
 * @return list<string>
 */
function routeNames(bool $isAdmin): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => ($route->uri() === 'admin' || str_starts_with($route->uri(), 'admin/')) === $isAdmin)
        ->filter(fn (RoutingRoute $route): bool => $isAdmin || (
            $route->getName() !== null
            && in_array('auth', $route->gatherMiddleware(), true)
            && str_starts_with(ltrim((string) $route->getControllerClass(), '\\'), 'App\\')
        ))
        ->map(fn (RoutingRoute $route): string => (string) $route->getName())
        ->sort()->values()->all();
}

test('every route is an action or left out on purpose', function (string $list, bool $isAdmin) {
    $listed = [...array_column($list::all(), 'route'), ...array_keys($list::LEFT_OUT)];
    $routes = routeNames($isAdmin);

    expect(array_values(array_diff($routes, $listed)))->toBe([], "New routes that {$list} does not have. ".HOW_TO_ADD)
        ->and(array_values(array_diff($listed, $routes)))->toBe([], "Routes that {$list} has and the CRM does not.")
        ->and($listed)->toBe(array_values(array_unique($listed)));
})->with([
    'admin panel' => [CoreActions::class, true],
    'records' => [RecordActions::class, false],
]);

test('an action that reads never changes anything', function () {
    foreach (app(AdminActionRegistry::class)->all() as $name => $action) {
        $isGet = in_array('GET', Route::getRoutes()->getByName($name)->methods(), true);

        expect($action->kind === ActionKind::Read)->toBe($isGet || in_array($name, READS_BY_POST, true), $name);
    }
});

test('deleting is always a sensitive action', function () {
    foreach (app(AdminActionRegistry::class)->all() as $name => $action) {
        if (in_array('DELETE', Route::getRoutes()->getByName($name)->methods(), true)) {
            expect($action->kind)->toBe(ActionKind::Sensitive, $name);
        }
    }
});

test('actions only name permissions that exist', function () {
    foreach (app(AdminActionRegistry::class)->all() as $name => $action) {
        foreach ($action->permissions as $permission) {
            expect(app(PermissionRegistry::class)->get($permission))->not->toBeNull("{$name}: {$permission}");
        }
    }
});
