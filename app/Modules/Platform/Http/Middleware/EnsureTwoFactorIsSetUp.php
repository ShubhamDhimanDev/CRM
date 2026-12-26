<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Models\User;
use App\Modules\Platform\Queries\TwoFactorRequirement;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leads a user whose role requires two-factor login to the security settings
 * until it is set up (DES-0003 "2FA per role", TASK-0141). Open sessions are
 * held to it as well, from their next request on.
 *
 * Runs in the `web` group. Pages that need no sign-in, such as the public
 * page of a quote, stay open.
 */
class EnsureTwoFactorIsSetUp
{
    /**
     * What setting it up takes: the page and its requests, confirming the
     * password and the email address, changing the password, signing out.
     */
    private const array OPEN_ROUTES = [
        'security.edit',
        'two-factor.*',
        'passkey.*',
        'password.*',
        'user-password.update',
        'verification.*',
        'logout',
    ];

    public function __construct(private readonly TwoFactorRequirement $requirement) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User
            || ! $this->needsSignIn($request->route())
            || $request->routeIs(...self::OPEN_ROUTES)
            || ! $this->requirement->isUnmetBy($user)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(Response::HTTP_FORBIDDEN, __('Your role requires two-factor login. Set it up in your security settings first.'));
        }

        return to_route('security.edit');
    }

    private function needsSignIn(mixed $route): bool
    {
        return $route instanceof Route && array_any(
            $route->gatherMiddleware(),
            fn (mixed $middleware): bool => is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:')),
        );
    }
}
