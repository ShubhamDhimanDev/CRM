<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\BouncedAddress;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Queries\RoleHolders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Notes that an email came back (DES-0039), even after the service said that it
 * arrived: some mail servers take an email first and return it later. When the
 * address is wrong for good, the CRM writes to it no more. Doing it twice
 * changes nothing.
 */
class RecordEmailBounce
{
    /**
     * Notification type.
     */
    public const string NOTIFICATION = 'communications.email_bounced';

    public function __construct(
        private readonly MarkMessageFailed $markFailed,
        private readonly TimelineTargetRegistry $targets,
        private readonly NotifyUsers $notifyUsers,
        private readonly RoleHolders $roleHolders,
    ) {}

    /**
     * @param  string  $reason  In words for staff
     * @param  bool  $isPermanent  Whether no email will ever arrive there
     */
    public function handle(CustomerMessage $message, string $reason, bool $isPermanent): void
    {
        DB::transaction(function () use ($message, $reason, $isPermanent): void {
            $message = CustomerMessage::query()->lockForUpdate()->findOrFail($message->id);

            if ($message->to_address === null || ! in_array($message->status, [MessageStatus::Queued, MessageStatus::Sent], true)) {
                return;
            }

            $message->update(['bounced_at' => CarbonImmutable::now(), 'delivered_at' => null]);
            $this->markFailed->handle($message->id, new MessageNotDelivered($reason), wasSent: true);

            if ($isPermanent) {
                BouncedAddress::query()->createOrFirst(['email' => BouncedAddress::normalize($message->to_address)], ['reason' => $reason, 'customer_message_id' => $message->id]);
            }

            // A campaign shows its own, and can have hundreds.
            if ($message->about_type !== EmailCampaign::ALIAS) {
                $this->alert($message, $reason);
            }
        });
    }

    /**
     * To whoever sent it, else to the owner of the deal or contact, else to
     * the Owners.
     */
    private function alert(CustomerMessage $message, string $reason): void
    {
        $record = $message->context ?? $message->contact;
        $target = $this->targets->forRecord($record);
        $user = User::query()->whereNull('deactivated_at')->find($message->sent_by ?? $target?->ownerIdOf($record) ?? $message->contact->owner_id);

        $this->notifyUsers->handle(
            self::NOTIFICATION,
            $user === null ? $this->roleHolders->activeUsersWith(DefaultRole::Owner) : [$user],
            new NotificationData(
                title: __('Email to :customer came back', ['customer' => $message->contact->display_name]),
                body: __('":subject" did not arrive. :reason', ['subject' => $message->subject, 'reason' => $reason]),
                url: $target?->urlOf($record),
                subject: $record,
            ),
            "email-bounced:{$message->id}",
        );
    }
}
