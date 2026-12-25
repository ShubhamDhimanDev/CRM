<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Queries\BrandAssets;
use App\Modules\Platform\Queries\PermissionNames;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Inertia\OnceProp;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly NavigationRegistry $navigation,
        private readonly ModuleRegistry $modules,
        private readonly PermissionNames $permissionNames,
        private readonly BrandAssets $brandAssets,
        private readonly Settings $settings,
    ) {}

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * Every page, guests included, gets the brand: name, image URLs,
     * colours and the theme CSS (DES-0002 "Branding delivery to the
     * frontend").
     *
     * Signed-in pages also get the menus built on the server, the enabled
     * module keys and, as a once prop keyed by the user and the authorization
     * version, the user's permission names (ADR-0009 section 5, DES-0002,
     * DES-0003 A10), plus the unread notification count, one indexed count
     * per request (DES-0008 "Notification centre"), and the currency that
     * amounts are shown in (DES-0009 M7). Guests get none of them.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'brand' => fn (): array => $this->brandAssets->props(),
            'auth' => [
                'user' => $user,
                ...($user instanceof User ? ['permissions' => $this->permissions($user)] : []),
            ],
            ...($user instanceof User ? [
                'navigation' => fn (): array => $this->navigation->forUser($user)->toArray(),
                'modules' => fn (): array => $this->modules->enabled(),
                'currency' => $this->currency(...),
                'notifications' => fn (): array => ['unreadCount' => $user->unreadNotifications()->count()],
            ] : []),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Null until the install has a currency.
     *
     * @return array{code: string, minorUnits: int, locale: string}|null
     */
    private function currency(): ?array
    {
        $regional = $this->settings->get(RegionalSettings::class);

        return $regional->currency === null ? null : [
            'code' => $regional->currency,
            'minorUnits' => Currency::of($regional->currency)->minorUnits(),
            'locale' => $regional->locale,
        ];
    }

    /**
     * The user's permission names, sent again only when the once key changes:
     * on another user's sign-in, or after any role, grant, team or module
     * change bumps the authorization version.
     */
    private function permissions(User $user): OnceProp
    {
        return Inertia::once(fn (): array => $this->permissionNames->forUser($user))->as($this->permissionNames->onceKey($user));
    }
}
