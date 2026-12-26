<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Contracts\DashboardRegistry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page people land on after signing in. What it shows comes from the
 * modules (`DashboardRegistry`), read after the page has opened.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardRegistry $dashboard): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('dashboard', [
            'hasSections' => $dashboard->hasAnyFor($user),
            'sections' => Inertia::defer(fn (): array => $dashboard->forUser($user)),
        ]);
    }
}
