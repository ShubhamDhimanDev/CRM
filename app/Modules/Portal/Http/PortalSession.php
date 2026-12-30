<?php

namespace App\Modules\Portal\Http;

use App\Modules\Portal\Data\PortalCustomer;
use App\Modules\Portal\Queries\FindPortalCustomer;
use Illuminate\Http\Request;

/**
 * The signed-in customer in the browser session, apart from the login of
 * staff: neither gives access to the other. It ends with the session, and
 * after `HOURS` at the latest.
 */
class PortalSession
{
    public const int HOURS = 12;

    private const string KEY = 'portal';

    public function __construct(private readonly FindPortalCustomer $findCustomer) {}

    public function start(Request $request, PortalCustomer $customer): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY, ['email' => $customer->email, 'until' => now()->addHours(self::HOURS)->getTimestamp()]);
    }

    public function end(Request $request): void
    {
        $request->session()->forget(self::KEY);
        $request->session()->regenerate();
    }

    public function customer(Request $request): ?PortalCustomer
    {
        $email = $request->session()->get(self::KEY.'.email');
        $until = $request->session()->get(self::KEY.'.until');

        return is_string($email) && is_int($until) && $until > now()->getTimestamp() ? $this->findCustomer->handle($email) : null;
    }
}
