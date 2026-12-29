<?php

namespace App\Modules\Communications\Jobs;

use App\Modules\Communications\Actions\MarkMessageFailed;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Throwable;

/**
 * Hands one stored email to the mail server (DES-0008 "Sending"). After the
 * last try the message is `failed`, and the timeline says so.
 *
 * It runs at least once: a worker that stops right after the mail server
 * accepted the email sends it again.
 */
class SendCustomerEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(public int $messageId)
    {
        $this->onQueue(QueueName::Notifications->value);
    }

    public function handle(): void
    {
        $message = CustomerMessage::query()->find($this->messageId);

        if ($message === null || $message->status !== MessageStatus::Queued) {
            return;
        }

        // Unsubscribed while the email waited.
        if ($message->is_marketing && ! app(MarketingConsent::class)->allowsAddress($message->contact_id, $message->to_address)) {
            $message->update(['status' => MessageStatus::Skipped, 'error' => SendCustomerMessage::unsubscribedReason()]);

            return;
        }

        foreach ($message->attachments ?? [] as $file) {
            if (! Storage::disk(StoreDocument::DISK)->exists($file['path'])) {
                $this->fail(new MessageNotDelivered(__('The attachment :name could not be found.', ['name' => $file['name']])));

                return;
            }
        }

        try {
            $sent = Mail::to($message->to_address)->send(new CustomerEmail($message));
        } catch (RfcComplianceException) {
            $this->fail(new MessageNotDelivered(__('The email address is not valid.')));

            return;
        } catch (TransportExceptionInterface $exception) {
            // Without the original, whose text can name the mail account.
            throw new MessageNotDelivered($exception->getCode() === 0
                ? __('The mail server could not be reached.')
                : __('The mail server refused the email (code :code).', ['code' => $exception->getCode()]));
        }

        $message->update([
            'status' => MessageStatus::Sent,
            'sent_at' => CarbonImmutable::now(),
            'provider_message_id' => Str::limit((string) $sent?->getMessageId(), 191, '') ?: null,
        ]);
    }

    /**
     * After the last try, or at once when another try cannot help.
     */
    public function failed(?Throwable $exception): void
    {
        app(MarkMessageFailed::class)->handle($this->messageId, $exception);
    }
}
