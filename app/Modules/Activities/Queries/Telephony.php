<?php

namespace App\Modules\Activities\Queries;

use App\Models\User;
use App\Modules\Activities\Contracts\TelephonyProvider;
use Illuminate\Contracts\Container\Container;

/**
 * The connected phone service, as adapters were registered for it (DES-0004 I1).
 */
class Telephony
{
    public function __construct(private readonly Container $container) {}

    public function find(): ?TelephonyProvider
    {
        foreach ($this->container->tagged(TelephonyProvider::class) as $provider) {
            if ($provider instanceof TelephonyProvider && $provider->isAvailable()) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Whether the user can call customers from the CRM; null when no phone
     * service is connected.
     *
     * @return 'ready'|'no_own_phone'|null
     */
    public function stateFor(User $user): ?string
    {
        return match (true) {
            $this->find() === null => null,
            $user->phone === null => 'no_own_phone',
            default => 'ready',
        };
    }
}
