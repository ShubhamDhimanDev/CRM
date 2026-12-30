<?php

namespace App\Modules\Portal\Http\Middleware;

use App\Modules\Portal\Data\PortalCustomer;
use App\Modules\Portal\Http\PortalSession;
use Closure;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only a signed-in customer pass and puts them on the request.
 */
class RequirePortalCustomer
{
    private const string ATTRIBUTE = 'portal_customer';

    public function __construct(private readonly PortalSession $session) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $customer = $this->session->customer($request);

        if ($customer === null) {
            return to_route('portal.sign-in');
        }

        $request->attributes->set(self::ATTRIBUTE, $customer);

        return $next($request);
    }

    public static function customerOf(Request $request): PortalCustomer
    {
        $customer = $request->attributes->get(self::ATTRIBUTE);

        return $customer instanceof PortalCustomer ? $customer : throw new LogicException('The route lacks the middleware '.self::class.'.');
    }
}
