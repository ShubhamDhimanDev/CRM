<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Data\MessageText;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Queries\CampaignAudience;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sends the next messages of the campaigns under way (DES-0033), run every
 * minute by the scheduler. All campaigns together keep to the messages per hour
 * of the settings, the oldest campaign first. SMS wait for the day (DES-0034).
 *
 * Filters and consent are read again each time, so somebody who unsubscribed
 * a minute ago gets nothing. A run that broke off goes on where it was: the key
 * of each email keeps an address from getting it twice.
 *
 * A campaign that cannot go on is paused with the reason, never sent to other
 * people than chosen.
 */
class SendDueCampaigns
{
    /**
     * So many failures in a row mean that the mail server or SMS service is the problem.
     */
    private const int FAILURES_MAX = 20;

    /**
     * Hours of the business clock in which marketing SMS go out: a phone
     * beeps, and many countries forbid it at night.
     */
    public const int SMS_FROM_HOUR = 9;

    public const int SMS_UNTIL_HOUR = 20;

    public function __construct(
        private readonly CampaignAudience $audience,
        private readonly SendCustomerMessage $sendCustomerMessage,
        private readonly MessageChannels $channels,
        private readonly Settings $settings,
    ) {}

    /**
     * @return int The number of messages handed to the queue
     */
    public function handle(): int
    {
        $this->startScheduled();
        $allowance = $this->allowance();
        $sent = 0;

        foreach (EmailCampaign::query()->with('sender')->where('status', CampaignStatus::Sending)->orderBy('started_at')->orderBy('id')->get() as $campaign) {
            if ($sent >= $allowance) {
                break;
            }

            if ($campaign->channel === ChannelType::Sms && ! $this->isSmsTime()) {
                continue;
            }

            try {
                $sent += $this->send($campaign, $allowance - $sent);
            } catch (Throwable $exception) {
                report($exception);
                $this->pause($campaign, __('Something went wrong while writing the messages. Go on to try again.'));
            }
        }

        return $sent;
    }

    private function startScheduled(): void
    {
        foreach (EmailCampaign::query()->where('status', CampaignStatus::Scheduled)->where('scheduled_at', '<=', CarbonImmutable::now())->get(['id']) as $due) {
            DB::transaction(function () use ($due): void {
                $campaign = EmailCampaign::query()->lockForUpdate()->find($due->id);

                if ($campaign?->status === CampaignStatus::Scheduled) {
                    $campaign->update(['status' => CampaignStatus::Sending, 'started_at' => CarbonImmutable::now()]);
                }
            });
        }
    }

    private function isSmsTime(): bool
    {
        $hour = CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone)->hour;

        return $hour >= self::SMS_FROM_HOUR && $hour < self::SMS_UNTIL_HOUR;
    }

    /**
     * This minute's part of the messages per hour.
     */
    private function allowance(): int
    {
        $rate = $this->settings->get(FollowUpSettings::class)->campaign_emails_per_hour;
        $minute = CarbonImmutable::now()->minute;

        return intdiv($rate * ($minute + 1), 60) - intdiv($rate * $minute, 60);
    }

    private function send(EmailCampaign $campaign, int $limit): int
    {
        $sender = $campaign->sender;

        if ($sender === null || $sender->deactivated_at !== null || $sender->cannot(EmailCampaign::PERMISSION)) {
            $this->pause($campaign, __('The person who sent this campaign may no longer do so. Somebody else can go on with it.'));

            return 0;
        }

        if (! $this->channels->has($campaign->channel)) {
            $this->pause($campaign, StartEmailCampaign::noServiceReason());

            return 0;
        }

        if ($this->isSendingFailing($campaign)) {
            $this->pause($campaign, $campaign->channel === ChannelType::Email
                ? __('The last :count emails could not be delivered. Check the email settings, then go on.', ['count' => self::FAILURES_MAX])
                : __('The last :count SMS could not be delivered. Check the SMS service under Admin, Connections, then go on.', ['count' => self::FAILURES_MAX]));

            return 0;
        }

        try {
            $state = $this->audience->resolve($sender, $campaign->filters);
        } catch (ValidationException) {
            $this->pause($campaign, StartEmailCampaign::brokenFilterReason());

            return 0;
        }

        $contacts = $this->audience->recipients($sender, $state, $campaign->channel)
            ->where('contacts.id', '>', $campaign->last_contact_id)
            ->orderBy('contacts.id')
            ->limit($limit)
            ->get();
        $sent = 0;

        foreach ($contacts as $contact) {
            // Paused since the run began.
            if (EmailCampaign::query()->whereKey($campaign->id)->where('status', CampaignStatus::Sending)->doesntExist()) {
                return $sent;
            }

            $message = $this->sendCustomerMessage->handle(new OutgoingMessage(
                template: EmailCampaign::TEMPLATE,
                subject: $campaign,
                contact: $contact,
                idempotencyKey: $campaign->messageKey((string) $contact->getAttribute(MarketingConsent::contactColumnFor($campaign->channel))),
                text: new MessageText($campaign->subject, $campaign->body, $campaign->channel),
            ));
            $sent += $message->wasRecentlyCreated ? 1 : 0;

            // Not through the model: progress is nothing for the audit log.
            EmailCampaign::query()->whereKey($campaign->id)->toBase()->update(['last_contact_id' => $contact->id]);
        }

        if ($contacts->count() < $limit) {
            $this->finish($campaign);
        }

        return $sent;
    }

    private function isSendingFailing(EmailCampaign $campaign): bool
    {
        $latest = CustomerMessage::query()
            ->where('about_type', EmailCampaign::ALIAS)
            ->where('about_id', $campaign->id)
            ->whereIn('status', [MessageStatus::Sent, MessageStatus::Failed])
            ->when($campaign->resumed_at !== null, fn ($query) => $query->where('created_at', '>=', $campaign->resumed_at))
            ->latest('id')
            ->limit(self::FAILURES_MAX)
            ->get(['id', 'status']);

        return $latest->count() === self::FAILURES_MAX && $latest->every(fn (CustomerMessage $message): bool => $message->status === MessageStatus::Failed);
    }

    private function pause(EmailCampaign $campaign, string $reason): void
    {
        $this->change($campaign, ['status' => CampaignStatus::Paused, 'pause_reason' => $reason]);
    }

    private function finish(EmailCampaign $campaign): void
    {
        $this->change($campaign, ['status' => CampaignStatus::Sent, 'finished_at' => CarbonImmutable::now()]);
    }

    /**
     * Unless a user paused it meanwhile.
     *
     * @param  array<string, mixed>  $values
     */
    private function change(EmailCampaign $campaign, array $values): void
    {
        DB::transaction(function () use ($campaign, $values): void {
            $current = EmailCampaign::query()->lockForUpdate()->find($campaign->id);

            if ($current?->status === CampaignStatus::Sending) {
                $current->update($values);
            }
        });
    }
}
