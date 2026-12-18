<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\SettingsSection;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the settings section of the generic admin settings routes
 * (`/admin/{module}/settings/{section}`, DES-0002 "Admin panel") and
 * guards it, in this order:
 *
 * 1. 404 when no settings-backed section is registered at the URL or its
 *    module is disabled;
 * 2. 403 when the user lacks the section's permission;
 * 3. Fortify's password confirmation when the section sets
 *    `confirmsPassword` and the password was not confirmed within
 *    `auth.password_timeout` (amendment 2026-12-14, P8), through Laravel's
 *    `RequirePassword` middleware.
 *
 * The section is then kept on the request for the controller and the Form
 * Request (`sectionOf()`).
 */
class ResolveSettingsSection
{
    public function __construct(
        private readonly SettingsSectionRegistry $sections,
        private readonly RequirePassword $requirePassword,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $moduleSlug = $request->route('module');
        $sectionSlug = $request->route('section');

        $section = is_string($moduleSlug) && is_string($sectionSlug)
            ? $this->sections->findBySlugs($moduleSlug, $sectionSlug)
            : null;

        abort_if($section === null || $section->settingsClass === null || ! $this->sections->isAvailable($section), 404);
        abort_unless($request->user()?->can($section->permission) === true, 403);

        $request->attributes->set(SettingsSection::class, $section);

        if ($section->confirmsPassword) {
            return $this->requirePassword->handle($request, $next);
        }

        return $next($request);
    }

    /**
     * The section this middleware resolved for the request.
     *
     * @throws LogicException when the route does not run this middleware
     */
    public static function sectionOf(Request $request): SettingsSection
    {
        $section = $request->attributes->get(SettingsSection::class);

        if (! $section instanceof SettingsSection) {
            throw new LogicException('The route must use the '.self::class.' middleware.');
        }

        return $section;
    }
}
