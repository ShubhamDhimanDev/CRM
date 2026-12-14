<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Contracts\ModuleRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The `module:<key>` route middleware (ADR-0009 section 5): every module
 * route group carries it, so a disabled module's routes stay registered
 * (route caching needs that) but answer 404. A key that is not registered
 * is never enabled, so a misspelt key also answers 404.
 */
class EnsureModuleEnabled
{
    /**
     * The alias routes use, as `module:<key>`.
     */
    public const string ALIAS = 'module';

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($this->modules->isEnabled($module), 404);

        return $next($request);
    }
}
