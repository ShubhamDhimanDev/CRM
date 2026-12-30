<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Communications\Events\ChatMessageReceived;
use App\Modules\Leads\Actions\CaptureChatLead;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * A customer who writes in a messaging app becomes a lead, or their message is
 * filed under the deal they have (DES-0036, #11).
 */
class CaptureLeadFromChat implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(private readonly CaptureChatLead $captureChatLead) {}

    public function viaQueue(): string
    {
        return QueueName::Default->value;
    }

    public function handle(ChatMessageReceived $event): void
    {
        $this->captureChatLead->handle($event->messageId);
    }
}
