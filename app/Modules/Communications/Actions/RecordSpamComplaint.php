<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Models\CustomerMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Notes that a customer marked an email as spam (DES-0039). It ends all
 * follow-up messages, like unsubscribing. Doing it twice changes nothing.
 */
class RecordSpamComplaint
{
    /**
     * Timeline entry type.
     */
    public const string COMPLAINED = 'communications.email_complained';

    public function __construct(
        private readonly OptOutOfMarketing $optOut,
        private readonly RecordTimelineEntry $recordTimelineEntry,
    ) {}

    public function handle(CustomerMessage $message): void
    {
        DB::transaction(function () use ($message): void {
            $message = CustomerMessage::query()->lockForUpdate()->findOrFail($message->id);

            if ($message->complained_at !== null || $message->to_address === null) {
                return;
            }

            $message->update(['complained_at' => CarbonImmutable::now()]);
            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::COMPLAINED,
                subject: $message,
                summary: __('Email marked as spam: :subject', ['subject' => $message->subject]),
                context: $message->context,
                contactId: $message->contact_id,
            ));
            $this->optOut->throughMessage($message);
        });
    }
}
