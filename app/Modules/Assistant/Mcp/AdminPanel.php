<?php

namespace App\Modules\Assistant\Mcp;

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Modules\Assistant\Data\AdminAction;
use App\Modules\Assistant\Data\PanelResult;
use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Enums\ContextKey;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Facade;
use Illuminate\Validation\ValidationException;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;
use Inertia\Support\Header;
use Inertia\Support\SessionKey;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Runs an action for a user, the way their browser would (DES-0014): through
 * the CRM's own route, middleware, Form Request and controller. Permissions,
 * record visibility, module switches, two-factor login, validation and the
 * audit log therefore work as they do on the page.
 *
 * Only what belongs to a browser is left out: cookies, the stored session,
 * the CSRF token and the shared page props.
 */
class AdminPanel
{
    private const array BROWSER_MIDDLEWARE = [
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        HandleAppearance::class,
        HandleInertiaRequests::class,
        AddLinkHeadersForPreloadedAssets::class,
    ];

    public function __construct(
        private readonly Application $app,
        private readonly Router $router,
    ) {}

    /**
     * @param  array<string, mixed>  $parameters  The route parameters
     * @param  array<string, mixed>  $fields  The form fields, or the query string of a page
     * @param  array<string, UploadedFile>  $files
     * @param  list<string>  $only  The parts of a page that are wanted; none for all it shows
     */
    public function run(User $user, AdminAction $action, array $parameters = [], array $fields = [], array $files = [], array $only = []): PanelResult
    {
        $destination = fn (Request $request, Route $route): Response => $this->router->prepareResponse($request, $route->run());
        $result = $this->send($user, $action, $parameters, $fields, $files, $destination);

        if ($result->component === null) {
            return $result;
        }

        // Parts a browser fetches in a second request, once the page is shown or asks for them.
        $later = array_values(array_diff($only === [] ? $result->deferred : $only, array_keys($result->data)));

        if ($later === []) {
            return $result;
        }

        $rest = $this->send($user, $action, $parameters, $fields, $files, $destination, [
            Header::PARTIAL_COMPONENT => $result->component,
            Header::PARTIAL_ONLY => implode(',', $later),
        ]);

        return $rest->isSuccessful ? PanelResult::success($result->message, [...$result->data, ...$rest->data]) : $rest;
    }

    /**
     * Sends the request through the route's middleware to `$destination`,
     * and turns the answer, or the panel's refusal, into a result.
     *
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $fields
     * @param  array<string, UploadedFile>  $files
     * @param  Closure(Request, Route): Response  $destination
     * @param  array<string, string>  $headers
     */
    public function send(User $user, AdminAction $action, array $parameters, array $fields, array $files, Closure $destination, array $headers = []): PanelResult
    {
        $outer = $this->app->make('request');

        try {
            $request = $this->request($action, $parameters, $fields, $files, $outer);
            $request->headers->add($headers);
            $this->enter($request, $user);

            $route = $this->router->getRoutes()->match($request);

            // A value such as "order" for an id would lead to another action.
            if ($route->getName() !== $action->route) {
                return PanelResult::failure('The parameters do not fit this action.');
            }

            $request->setRouteResolver(fn (): Route => $route);

            $response = (new Pipeline($this->app))
                ->send($request)
                ->through([TrimStrings::class, ConvertEmptyStringsToNull::class, ...$this->middlewareOf($route), $this->markSource(...)])
                ->then(fn (Request $request): Response => $destination($request, $route));

            return $this->read($request, $response);
        } catch (UrlGenerationException) {
            return PanelResult::failure('A parameter is missing. This action needs: '.implode(', ', $this->router->getRoutes()->getByName($action->route)?->parameterNames() ?? []).'.');
        } catch (ValidationException $exception) {
            return PanelResult::failure('The panel did not accept these values; nothing was saved.', $exception->errors());
        } catch (AuthorizationException $exception) {
            return PanelResult::failure('Not allowed: '.$exception->getMessage());
        } catch (ModelNotFoundException) {
            return PanelResult::failure('There is no such record.');
        } catch (HttpExceptionInterface $exception) {
            return PanelResult::failure($this->describe($exception));
        } finally {
            $this->leave($outer);
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $fields
     * @param  array<string, UploadedFile>  $files
     *
     * @throws UrlGenerationException when a route parameter is missing
     */
    private function request(AdminAction $action, array $parameters, array $fields, array $files, Request $outer): Request
    {
        $route = $this->router->getRoutes()->getByName($action->route);
        abort_if($route === null, 404);

        $names = $route->parameterNames();
        $parameters = array_filter(
            array_intersect_key($parameters, array_flip($names)),
            fn (mixed $value): bool => is_string($value) || is_int($value),
        );
        $method = collect($route->methods())->first(fn (string $method): bool => $method !== 'HEAD', 'GET');

        $server = array_filter([
            'REMOTE_ADDR' => $outer->ip(),
            'HTTP_USER_AGENT' => $outer->userAgent(),
        ]) + [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            'HTTP_X_INERTIA' => 'true',
        ];

        // Relative to the app's own address, so that the path always matches.
        $url = $outer->root().route($action->route, $parameters, absolute: false);

        if ($method === 'GET') {
            // An address only holds text: 5 becomes "5", as the pages expect.
            parse_str(http_build_query($fields), $fields);
        }

        if ($method === 'GET' || $files !== []) {
            return Request::create($url, $method, $fields, files: $files, server: $server);
        }

        return Request::create($url, $method, server: ['CONTENT_TYPE' => 'application/json'] + $server, content: json_encode((object) $fields, JSON_THROW_ON_ERROR));
    }

    /**
     * Makes the request and the user the current ones. The session is only
     * kept in memory: it carries the panel's messages and is never saved.
     */
    private function enter(Request $request, User $user): void
    {
        $session = $this->app->make('session')->driver();
        $session->flush();
        // Connecting Claude asked for the password (routes/web.php).
        $session->put('auth.password_confirmed_at', now()->getTimestamp());
        $request->setLaravelSession($session);

        $this->app->instance('request', $request);
        Facade::clearResolvedInstance('request');

        Auth::guard('web')->setUser($user);

        Inertia::flushShared();
    }

    private function leave(Request $outer): void
    {
        $this->app->make('session')->driver()->flush();
        Inertia::flushShared();

        $this->app->instance('request', $outer);
        Facade::clearResolvedInstance('request');
    }

    /**
     * @return list<Closure|string>
     */
    private function middlewareOf(Route $route): array
    {
        return array_values(array_filter(
            $this->router->gatherRouteMiddleware($route),
            fn (mixed $middleware): bool => ! is_string($middleware) || ! array_any(
                self::BROWSER_MIDDLEWARE,
                fn (string $browser): bool => is_a($middleware, $browser, true),
            ),
        ));
    }

    /**
     * The audit log names Claude as the way a change was made.
     *
     * @param  Closure(Request): mixed  $next
     */
    private function markSource(Request $request, Closure $next): mixed
    {
        Context::addHidden(ContextKey::AuditSource->value, AuditSource::Assistant->value);

        return $next($request);
    }

    private function read(Request $request, Response $response): PanelResult
    {
        if ($response instanceof RedirectResponse) {
            return $this->readRedirect($request, $response);
        }

        if ($response->isEmpty()) {
            return PanelResult::success('Done.');
        }

        if (! $response instanceof JsonResponse) {
            return PanelResult::failure('This page cannot be read here.');
        }

        $data = $response->getData(true);
        $data = is_array($data) ? $data : ['value' => $data];

        if (! $response->headers->has('X-Inertia')) {
            return PanelResult::success('Read.', $data);
        }

        return PanelResult::success(
            'Read.',
            array_diff_key((array) ($data['props'] ?? []), ['adminNavigation' => true, 'errors' => true]),
            is_string($data['component'] ?? null) ? $data['component'] : null,
            array_values(array_filter(Arr::flatten((array) ($data['deferredProps'] ?? [])), is_string(...))),
        );
    }

    /**
     * A save is answered with a redirect: how it went is in the toast, and
     * the address says where the record is, such as `/contacts/12`.
     */
    private function readRedirect(Request $request, RedirectResponse $response): PanelResult
    {
        $flash = $this->app->make('session')->driver()->get(SessionKey::FLASH_DATA);
        $flash = is_array($flash) ? $flash : [];
        $toast = is_array($flash['toast'] ?? null) ? $flash['toast'] : [];
        $message = match (true) {
            is_string($toast['message'] ?? null) => $toast['message'],
            $request->isMethod('GET') => 'This page cannot be shown now; the CRM leads to another page instead.',
            default => 'Done.',
        };

        if (($toast['type'] ?? null) === 'error') {
            return PanelResult::failure($message);
        }

        $page = $this->pageOf($request, $response);
        $data = [...($page === null ? [] : ['page' => $page]), ...array_diff_key($flash, ['toast' => true])];

        return PanelResult::success($message, $data === [] ? [] : ['message' => $message, ...$data]);
    }

    /**
     * The path a redirect leads to. "Back" leads to the start page here, as
     * there is no page Claude came from, and says nothing.
     */
    private function pageOf(Request $request, RedirectResponse $response): ?string
    {
        $url = $response->getTargetUrl();
        $path = str_starts_with($url, $request->root()) ? substr($url, strlen($request->root())) : '';

        return $path === '' || $path === '/' ? null : $path;
    }

    private function describe(HttpExceptionInterface $exception): string
    {
        $message = $exception->getMessage();

        return match ($exception->getStatusCode()) {
            403 => 'Not allowed: '.($message === '' ? 'your role does not permit this.' : $message),
            404 => 'Not found: there is no such record or page, or its module is switched off.',
            429 => 'Too many requests. Wait a minute and try again.',
            default => $message === '' ? 'The panel refused this (HTTP '.$exception->getStatusCode().').' : $message,
        };
    }
}
