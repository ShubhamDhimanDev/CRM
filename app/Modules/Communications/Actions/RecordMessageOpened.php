<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Models\CustomerMessage;
use Illuminate\Support\Facades\DB;

/**
 * Notes that a mail program loaded the picture in an email (DES-0025, #55).
 * The first time puts an entry on the timeline. It is a hint, no proof: some
 * mail programs load pictures by themselves, others never do.
 */
class RecordMessageOpened
{
    /**
     * Timeline entry type.
     */
    public const string EMAIL_OPENED = 'communications.email_opened';

    public function __construct(private readonly RecordTimelineEntry $recordTimelineEntry) {}

    /**
     * An unknown token does nothing.
     */
    public function handle(string $linkToken): void
    {
        $message = CustomerMessage::query()->where('link_token', $linkToken)->first();

        if ($message === null) {
            return;
        }

        DB::transaction(function () use ($message): void {
            $opens = fn () => CustomerMessage::query()->whereKey($message->id)->toBase();
            $isFirst = $opens()->whereNull('opened_at')->update(['opened_at' => now(), 'open_count' => 1]) === 1;

            if (! $isFirst) {
                $opens()->increment('open_count');

                return;
            }

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::EMAIL_OPENED,
                subject: $message,
                summary: __('Email opened: :subject', ['subject' => $message->subject]),
                context: $message->context,
                contactId: $message->contact_id,
            ));
        });
    }
}
