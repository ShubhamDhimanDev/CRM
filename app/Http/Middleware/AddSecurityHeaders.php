<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser protection for every answer: other websites cannot put the CRM in a
 * frame, files are never read as another type, and other websites learn only
 * the CRM's address, not the page. Pages run only the CRM's own scripts, and
 * browsers that opened the CRM over HTTPS stay on HTTPS. A stricter header a
 * route sets itself stays, and a page that shows an outside service, such as a
 * map, names its addresses with `allowSources()`.
 */
class AddSecurityHeaders
{
    private const string SOURCES = 'content_security_sources';

    private const array HEADERS = [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
    ];

    /**
     * 30 days, for this host only. Browsers remember it, so a longer time
     * would lock people out of an install that loses its certificate.
     */
    private const string HTTPS_ONLY = 'max-age=2592000';

    /**
     * Lets the page that answers this request also load from these addresses.
     * It holds until the browser loads another page in full.
     *
     * @param  array<string, list<string>>  $sources  By directive
     */
    public static function allowSources(Request $request, array $sources): void
    {
        $request->attributes->set(self::SOURCES, $sources);
    }

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        $headers = self::HEADERS;

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = self::HTTPS_ONLY;
        }

        if ($this->isPage($response) && ! Vite::isRunningHot()) {
            $headers['Content-Security-Policy'] = $this->contentPolicy($nonce, $request->attributes->get(self::SOURCES, []));
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function isPage(Response $response): bool
    {
        return str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
    }

    /**
     * Styles may be inline, because the interface components add their own.
     * Pictures may come from any HTTPS address, for the previews of emails.
     * There is no `form-action`: it would also refuse the redirect back to
     * the service a user connects.
     *
     * @param  array<string, list<string>>  $sources
     */
    private function contentPolicy(string $nonce, array $sources): string
    {
        $policy = array_merge_recursive([
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
            'font-src' => ["'self'", 'data:'],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'frame-ancestors' => ["'self'"],
        ], $sources);

        return implode('; ', array_map(fn (string $directive, array $allowed): string => $directive.' '.implode(' ', $allowed), array_keys($policy), $policy));
    }
}
