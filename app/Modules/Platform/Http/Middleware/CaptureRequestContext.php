<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Enums\ContextKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts the request metadata the audit log needs into hidden Context
 * (DES-0003 "Request metadata").
 *
 * Hidden Context travels with queued jobs, so work a user starts keeps the
 * request id, IP address and user agent when a worker finishes it. The actor
 * is added when a job is dispatched (`CaptureActorForQueuedWork`), so it is
 * whoever is signed in at that moment.
 * The request id is generated here and never taken from a client header.
 */
class CaptureRequestContext
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Context::addHidden([
            ContextKey::RequestId->value => (string) Str::uuid(),
            ContextKey::IpAddress->value => $request->ip(),
            ContextKey::UserAgent->value => Str::substr((string) $request->userAgent(), 0, 255) ?: null,
            ContextKey::AuditSource->value => AuditSource::Web->value,
        ]);

        return $next($request);
    }
}
