<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gives up on a waiting message: it is `failed`, and the timeline says why.
 * Or on one the
 * provider took and could not deliver. Only the text of a `MessageNotDelivered` is shown; any other error can
 * hold what staff should not read.
 */
class MarkMessageFailed
{
    public function __construct(
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly TemplateRegistry $templates,
    ) {}

    /**
     * @param  bool  $wasSent  The provider took it before it failed
     */
    public function handle(int $messageId, ?Throwable $exception, bool $wasSent = false): void
    {
        DB::transaction(function () use ($messageId, $exception, $wasSent): void {
            $message = CustomerMessage::query()->lockForUpdate()->find($messageId);

            if ($message === null || ($message->status !== MessageStatus::Queued && ! ($wasSent && $message->status === MessageStatus::Sent))) {
                return;
            }

            $isEmail = $message->channel === ChannelType::Email;
            $reason = match (true) {
                $exception instanceof MessageNotDelivered => $exception->getMessage(),
                $isEmail => __('The email could not be sent.'),
                default => __('The SMS could not be sent.'),
            };

            $message->update(['status' => MessageStatus::Failed, 'error' => Str::limit($reason, CustomerMessage::MAX_ERROR_LENGTH - 3)]);

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: $isEmail ? SendCustomerMessage::EMAIL_NOT_SENT : SendCustomerMessage::SMS_NOT_SENT,
                subject: $message,
                summary: $isEmail
                    ? __('Email not delivered: :subject. :reason', ['subject' => $message->subject, 'reason' => $reason])
                    : __('SMS not delivered: :message. :reason', ['message' => $this->label($message), 'reason' => $reason]),
                context: $message->context,
                contactId: $message->contact_id,
                properties: ['template' => $message->template_key],
            ));
        });
    }

    private function label(CustomerMessage $message): string
    {
        $key = (string) $message->template_key;

        return $this->templates->has($key) ? __($this->templates->get($key)->label) : $key;
    }
}
