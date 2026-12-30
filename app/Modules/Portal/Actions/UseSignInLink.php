<?php

namespace App\Modules\Portal\Actions;

use App\Modules\Portal\Data\PortalCustomer;
use App\Modules\Portal\Models\PortalSignIn;
use App\Modules\Portal\Queries\FindPortalCustomer;
use SensitiveParameter;

/**
 * Uses up a sign-in link (DES-0031).
 */
class UseSignInLink
{
    public function __construct(private readonly FindPortalCustomer $findCustomer) {}

    /**
     * @return PortalCustomer|null Null when the link is unknown, used or too old, or nobody has the address any more
     */
    public function handle(#[SensitiveParameter] string $token): ?PortalCustomer
    {
        $signIn = PortalSignIn::query()->usable($token)->first();

        // Of two requests at once only one changes the row.
        if ($signIn === null || PortalSignIn::query()->usable($token)->update(['used_at' => now()]) !== 1) {
            return null;
        }

        return $this->findCustomer->handle($signIn->email);
    }
}
