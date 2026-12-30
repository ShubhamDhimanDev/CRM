<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Notes what a provider says about a message it took earlier (DES-0034): it
 * reached the customer's phone, or it did not. The reports can come twice and
 * in any order; that it arrived is the last word.
 */
class RecordMessageDelivery
{
    public function __construct(private readonly MarkMessageFailed $markFailed) {}

    /**
     * @param  string  $reference  Of the `TextMessage`
     * @param  string|null  $failure  Why it did not arrive, in words for staff; null when it did
     * @return bool Whether the reference is one of a customer message
     */
    public function handle(string $reference, ?string $failure): bool
    {
        $id = preg_match('/^message-(\d+)$/D', $reference, $match) === 1 ? (int) $match[1] : 0;

        return DB::transaction(function () use ($id, $failure): bool {
            $message = CustomerMessage::query()->lockForUpdate()->find($id);

            if ($message === null) {
                return false;
            }

            if ($message->delivered_at !== null || ! in_array($message->status, [MessageStatus::Queued, MessageStatus::Sent], true)) {
                return true;
            }

            if ($failure !== null) {
                $this->markFailed->handle($message->id, new MessageNotDelivered($failure), wasSent: true);

                return true;
            }

            $now = CarbonImmutable::now();
            $message->update(['status' => MessageStatus::Sent, 'sent_at' => $message->sent_at ?? $now, 'delivered_at' => $now]);

            return true;
        });
    }
}
