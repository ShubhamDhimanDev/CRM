<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Portal\Actions\UseSignInLink;
use App\Modules\Portal\Http\PortalSession;
use App\Modules\Portal\Http\Requests\SignInLinkRequest;
use App\Modules\Portal\Jobs\SendSignInLink;
use App\Modules\Portal\Models\PortalSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Signing in to the customer portal with a link by email (DES-0031).
 */
class PortalSignInController extends Controller
{
    /**
     * Where the address is kept for the page that says a link was sent.
     */
    private const string SENT_TO = 'portal_link_sent_to';

    public function __construct(
        private readonly PortalSession $session,
        private readonly Settings $settings,
    ) {}

    public function create(Request $request): Response|RedirectResponse
    {
        if ($this->session->customer($request) !== null) {
            return to_route('portal.overview');
        }

        return Inertia::render('portal/public/sign-in', [
            'sentTo' => $request->session()->get(self::SENT_TO),
            'minutes' => SendSignInLink::MINUTES,
            'contact' => $this->contact(),
        ]);
    }

    /**
     * The same answer for every address.
     */
    public function store(SignInLinkRequest $request): RedirectResponse
    {
        $email = $request->string('email')->trim()->toString();
        SendSignInLink::dispatch($email);

        return to_route('portal.sign-in')->with(self::SENT_TO, $email);
    }

    /**
     * Opening the link signs nobody in, because mail filters open every link
     * and would use it up. The button on the page does.
     */
    public function confirm(Request $request, string $token): Response|RedirectResponse
    {
        $isUsable = PortalSignIn::query()->usable($token)->exists();

        if (! $isUsable && $this->session->customer($request) !== null) {
            return to_route('portal.overview');
        }

        return Inertia::render('portal/public/enter', [
            'token' => $token,
            'isUsable' => $isUsable,
            'contact' => $this->contact(),
        ]);
    }

    public function enter(Request $request, string $token, UseSignInLink $useSignInLink): RedirectResponse
    {
        $customer = $useSignInLink->handle($token);

        if ($customer === null) {
            return to_route('portal.enter', ['token' => $token]);
        }

        $this->session->start($request, $customer);

        return to_route('portal.overview');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->session->end($request);

        return to_route('portal.sign-in');
    }

    /**
     * @return array{phone: string|null, email: string|null}
     */
    private function contact(): array
    {
        return $this->settings->get(BusinessSettings::class)->contact();
    }
}
