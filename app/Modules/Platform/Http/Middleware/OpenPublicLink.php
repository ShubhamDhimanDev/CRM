<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Data\OpenedPublicLink;
use App\Modules\Platform\Queries\ResolvePublicLink;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The `public_link` or `public_link:<purpose>` route middleware of every
 * address under `/p/{token}` (DES-0009 "Public links"): puts the
 * `OpenedPublicLink` on the request, or answers 410 with a plain page. A form
 * sent through a link that stopped working goes to that page too.
 *
 * The address is the key to the document. So the browser never names it to
 * another site or in the log lines of the page's own files, search engines
 * leave it out, and nothing keeps a copy of the page.
 */
class OpenPublicLink
{
    /**
     * The alias routes use, as `public_link:<purpose>`.
     */
    public const string ALIAS = 'public_link';

    public function __construct(private readonly ResolvePublicLink $links) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, ?string $purpose = null): Response
    {
        $token = $request->route('token');
        $token = is_string($token) ? $token : '';
        $opened = $this->links->handle($token, $purpose);
        $opened?->putOn($request);

        $response = match (true) {
            $opened !== null => $next($request),
            // A form of a page that was still open: the address of the link
            // tells what happened, and can be loaded again.
            ! $request->isMethodSafe() => redirect()->route('platform.public_links.show', ['token' => $token]),
            default => Inertia::render('public/link-invalid', ['reason' => $this->links->closedReason($token, $purpose)])
                ->toResponse($request)
                ->setStatusCode(Response::HTTP_GONE),
        };

        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
