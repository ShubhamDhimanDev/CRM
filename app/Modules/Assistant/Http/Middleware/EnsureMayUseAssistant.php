<?php

namespace App\Modules\Assistant\Http\Middleware;

use App\Models\User;
use App\Modules\Assistant\Providers\AssistantServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps out a token whose user was deactivated or lost the permission to
 * connect Claude. Each action is checked again by the panel itself.
 */
class EnsureMayUseAssistant
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Roles and permissions belong to the "web" guard, so from here on the
        // token's user is the signed-in user there. No session is involved.
        if ($user instanceof User) {
            Auth::shouldUse('web');
            Auth::guard('web')->setUser($user);
        }

        abort_unless(
            $user instanceof User && $user->deactivated_at === null && $user->can(AssistantServiceProvider::PERMISSION),
            403,
            __('You may not use Claude with this CRM.'),
        );

        return $next($request);
    }
}
