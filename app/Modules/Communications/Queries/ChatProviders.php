<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\ChatProvider;
use App\Modules\Communications\Models\Chat;
use Illuminate\Contracts\Container\Container;

/**
 * The messaging apps adapters were registered for (DES-0004 I1).
 */
class ChatProviders
{
    public function __construct(private readonly Container $container) {}

    /**
     * Those an account is connected for now.
     *
     * @return list<ChatProvider>
     */
    public function available(): array
    {
        return array_values(array_filter($this->all(), fn (ChatProvider $provider): bool => $provider->isAvailable()));
    }

    /**
     * What sends in this chat now; null while the account it was written to
     * is not connected.
     */
    public function working(Chat $chat): ?ChatProvider
    {
        return array_find($this->available(), fn (ChatProvider $provider): bool => $provider->key() === $chat->channel && $provider->accountId() === $chat->account_id);
    }

    /**
     * What an app is called, also while nothing is connected.
     */
    public function label(string $channel): string
    {
        return array_find($this->all(), fn (ChatProvider $provider): bool => $provider->key() === $channel)?->label() ?? $channel;
    }

    /**
     * @return list<ChatProvider>
     */
    private function all(): array
    {
        $providers = [];

        foreach ($this->container->tagged(ChatProvider::class) as $provider) {
            if ($provider instanceof ChatProvider) {
                $providers[] = $provider;
            }
        }

        return $providers;
    }
}
