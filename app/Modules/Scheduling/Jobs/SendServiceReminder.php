<?php

namespace App\Modules\Scheduling\Jobs;

use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Communications\Queries\MessageRoutes;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Scheduling\Queries\ServiceDays;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Emails one customer about everything of theirs that is due for service
 * (DES-0028). It looks again whether anything is, so running twice sends one
 * email. Nothing happens while the customer cannot be reached or has
 * unsubscribed; the timeline is not filled with that every day.
 */
class SendServiceReminder implements ShouldQueue
{
    use Queueable;

    public const string TEMPLATE = 'service_reminder';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 300];

    public function __construct(public int $contactId)
    {
        $this->onQueue(QueueName::Notifications->value);
    }

    public function handle(ServiceDays $serviceDays, MessageRoutes $routes, MarketingConsent $consent, SendCustomerMessage $sendCustomerMessage): void
    {
        DB::transaction(function () use ($serviceDays, $routes, $consent, $sendCustomerMessage): void {
            $contact = Contact::query()->lockForUpdate()->find($this->contactId);

            if ($contact === null || $routes->to(self::TEMPLATE, $contact) === [] || ! $consent->allows($contact)) {
                return;
            }

            $services = $serviceDays->toRemindOf($contact);

            if ($services === null) {
                return;
            }

            $message = $sendCustomerMessage->handle(new OutgoingMessage(
                template: self::TEMPLATE,
                subject: $services->first(),
                contact: $contact,
                context: $contact,
                records: ['service' => $services],
            ));

            if ($message->status === MessageStatus::Skipped) {
                return;
            }

            foreach ($services->reminders as $reminder) {
                $reminder->fill(['reminded_at' => now()])->save();
            }
        }, attempts: 3);
    }
}
