<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Models\Mailbox;
use Illuminate\Contracts\Container\Container;

/**
 * The mailbox services adapters were registered for (DES-0004 I1).
 */
class MailboxProviders
{
    public function __construct(private readonly Container $container) {}

    /**
     * Those users can connect a mailbox of now.
     *
     * @return list<MailboxProvider>
     */
    public function available(): array
    {
        $available = [];

        foreach ($this->container->tagged(MailboxProvider::class) as $provider) {
            if ($provider instanceof MailboxProvider && $provider->isAvailable()) {
                $available[] = $provider;
            }
        }

        return $available;
    }

    /**
     * An available one by its key.
     */
    public function find(string $key): ?MailboxProvider
    {
        return array_find($this->available(), fn (MailboxProvider $provider): bool => $provider->key() === $key);
    }

    /**
     * By its key, also while it is switched off, to disconnect it.
     */
    public function named(string $key): ?MailboxProvider
    {
        foreach ($this->container->tagged(MailboxProvider::class) as $provider) {
            if ($provider instanceof MailboxProvider && $provider->key() === $key) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * What reads and sends for this mailbox now; null while it cannot.
     */
    public function working(Mailbox $mailbox): ?MailboxProvider
    {
        $provider = $mailbox->isActive() && $mailbox->user->deactivated_at === null ? $this->find($mailbox->provider) : null;

        return $provider?->isConnected($mailbox->user_id) === true ? $provider : null;
    }
}
