<?php

namespace Tests\Feature\Modules\Communications\Fixtures;

use App\Modules\Communications\Contracts\MessageChannel;
use App\Modules\Communications\Data\TextMessage;
use App\Modules\Communications\Enums\ChannelType;
use Throwable;

/**
 * An SMS service in memory.
 */
class FakeSmsService implements MessageChannel
{
    /**
     * @var list<TextMessage>
     */
    public array $sent = [];

    public bool $isAvailable = true;

    public bool $acceptsReplies = true;

    public ?Throwable $failure = null;

    public static function register(): self
    {
        $fake = new self;
        app()->instance(self::class, $fake);
        app()->tag([self::class], MessageChannel::class);

        return $fake;
    }

    public function key(): string
    {
        return 'fake_sms';
    }

    public function channel(): ChannelType
    {
        return ChannelType::Sms;
    }

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function acceptsReplies(): bool
    {
        return $this->acceptsReplies;
    }

    public function send(TextMessage $message): ?string
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->sent[] = $message;

        return 'sms-'.count($this->sent);
    }
}
