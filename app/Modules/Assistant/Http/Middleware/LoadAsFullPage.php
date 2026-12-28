<?php

namespace App\Modules\Assistant\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signing in and confirming the password lead here through an Inertia
 * request, which cannot show a page that is not an Inertia page, nor follow
 * the way back to Claude. The browser then loads the address itself.
 */
class LoadAsFullPage
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $request->hasHeader('X-Inertia') ? Inertia::location($request->fullUrl()) : $next($request);
    }
}
