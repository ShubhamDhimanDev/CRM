<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Models\User;
use App\Modules\Platform\Contracts\NavigationRegistry;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares `adminNavigation` with every admin page (DES-0002 "Admin panel",
 * middleware row): the settings sections and admin items the user may
 * open, grouped for the admin side menu.
 */
class ShareAdminNavigation
{
    /**
     * The alias admin pages of other modules use, since the class itself is
     * internal to Platform (DES-0001 rule 1).
     */
    public const string ALIAS = 'admin.navigation';

    public function __construct(private readonly NavigationRegistry $navigation) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            Inertia::share('adminNavigation', fn (): array => $this->navigation->adminForUser($user));
        }

        return $next($request);
    }
}
