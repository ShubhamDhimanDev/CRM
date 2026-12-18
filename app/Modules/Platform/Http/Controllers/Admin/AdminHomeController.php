<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Contracts\NavigationRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * `/admin`: sends the user to the first admin page they may open
 * (DES-0002 "Admin panel", URLs row); 403 when there is none.
 */
class AdminHomeController extends Controller
{
    public function __invoke(Request $request, NavigationRegistry $navigation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $firstLink = $navigation->adminForUser($user)[0]['items'][0] ?? null;
        abort_if($firstLink === null, 403);

        return redirect($firstLink['href']);
    }
}
