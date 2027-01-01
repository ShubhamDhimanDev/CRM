<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Notes what a provider says about a message it took earlier (DES-0034,
 * DES-0039): it reached the customer, or it did not. The reports can come twice and
 * in any order; that it arrived is the last word.
 */
class RecordMessageDelivery
{
    /**
     * Timeline entry type.
     */
    public const string EMAIL_DELIVERED = 'communications.email_delivered';

    public function __construct(
        private readonly MarkMessageFailed $markFailed,
        private readonly RecordTimelineEntry $recordTimelineEntry,
    ) {}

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

            // A campaign counts its own, and can have thousands.
            if ($message->channel === ChannelType::Email && $message->about_type !== EmailCampaign::ALIAS) {
                $this->recordTimelineEntry->handle(new TimelineEntry(
                    type: self::EMAIL_DELIVERED,
                    subject: $message,
                    summary: __('Email delivered: :subject', ['subject' => $message->subject]),
                    context: $message->context,
                    contactId: $message->contact_id,
                ));
            }

            return true;
        });
    }
}
