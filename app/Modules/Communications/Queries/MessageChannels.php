<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\MessageChannel;
use App\Modules\Communications\Enums\ChannelType;
use Illuminate\Contracts\Container\Container;

/**
 * The ways messages can go besides email, as adapters were registered for
 * them (DES-0004 I1).
 */
class MessageChannels
{
    public function __construct(private readonly Container $container) {}

    /**
     * What sends such messages now, or null when nothing is connected.
     */
    public function find(ChannelType $type): ?MessageChannel
    {
        foreach ($this->container->tagged(MessageChannel::class) as $channel) {
            if ($channel instanceof MessageChannel && $channel->channel() === $type && $channel->isAvailable()) {
                return $channel;
            }
        }

        return null;
    }

    /**
     * Whether messages can go this way. Email always can.
     */
    public function has(ChannelType $type): bool
    {
        return $type === ChannelType::Email || $this->find($type) !== null;
    }
}
