<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a deactivated user out (DES-0003 "Gate order": deactivated users
 * never reach the gate). Sign-in itself is refused by the Fortify and
 * passkey login hooks; this middleware ends a session that was open when the
 * user was deactivated, or that a remember-me cookie would restore.
 *
 * Runs in the `web` group on every request. The user is read from the
 * database on each request, so deactivation takes effect on the next one.
 */
class EnsureUserIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User || $user->deactivated_at === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $message = __('Your account is deactivated.');

        if ($request->expectsJson()) {
            abort(Response::HTTP_FORBIDDEN, $message);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
