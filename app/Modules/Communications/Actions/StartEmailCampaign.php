<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Queries\CampaignAudience;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\DocumentSeller;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends a drafted campaign now or at a later time, or goes on with a paused
 * one (DES-0033). `SendDueCampaigns` sends the messages, with the rights of the
 * actor. The caller authorises `communications.campaign.send`.
 */
class StartEmailCampaign
{
    public function __construct(
        private readonly CampaignAudience $audience,
        private readonly MessageChannels $channels,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  CarbonImmutable|null  $at  Null for now
     *
     * @throws ValidationException keyed `campaign` or `scheduled_at`
     */
    public function handle(User $actor, EmailCampaign $campaign, ?CarbonImmutable $at = null): EmailCampaign
    {
        if ($at !== null && ($at->isPast() || $at->isAfter(CarbonImmutable::now()->addYear()))) {
            throw ValidationException::withMessages(['scheduled_at' => __('Choose a time in the next 12 months.')]);
        }

        $seller = DocumentSeller::fromSettings($this->settings->get(BusinessSettings::class), $this->settings->get(BrandSettings::class));

        // Laws against spam ask for a way to reach the sender.
        if ($seller->contactLines() === []) {
            throw ValidationException::withMessages(['campaign' => __('First enter the phone number, email address or website of your business under Admin, Business. Customers who get a campaign need a way to reach you.')]);
        }

        $this->ensureCanSend($campaign);

        return DB::transaction(function () use ($actor, $campaign, $at): EmailCampaign {
            $campaign = SaveEmailCampaign::locked($campaign, CampaignStatus::Draft);

            if ($this->recipients($actor, $campaign) === 0) {
                throw ValidationException::withMessages(['campaign' => __('Nobody would get this. Campaigns only go to customers who agreed to it.')]);
            }

            $campaign->update([
                'status' => $at === null ? CampaignStatus::Sending : CampaignStatus::Scheduled,
                'scheduled_at' => $at,
                'started_at' => $at === null ? CarbonImmutable::now() : null,
                'sent_by' => $actor->id,
            ]);

            return $campaign;
        });
    }

    /**
     * The customers who were not written to yet, chosen with the rights of
     * the actor from here on.
     *
     * @throws ValidationException keyed `campaign`
     */
    public function resume(User $actor, EmailCampaign $campaign): EmailCampaign
    {
        $this->ensureCanSend($campaign);

        return DB::transaction(function () use ($actor, $campaign): EmailCampaign {
            $campaign = SaveEmailCampaign::locked($campaign, CampaignStatus::Paused);
            $this->recipients($actor, $campaign);

            $campaign->update([
                'status' => CampaignStatus::Sending,
                'pause_reason' => null,
                'resumed_at' => CarbonImmutable::now(),
                'sent_by' => $actor->id,
            ]);

            return $campaign;
        });
    }

    /**
     * @throws ValidationException keyed `campaign`
     */
    private function ensureCanSend(EmailCampaign $campaign): void
    {
        if (! $this->channels->has($campaign->channel)) {
            throw ValidationException::withMessages(['campaign' => self::noServiceReason()]);
        }
    }

    public static function noServiceReason(): string
    {
        return __('No SMS service is connected. Connect one under Admin, Connections.');
    }

    /**
     * @throws ValidationException keyed `campaign`
     */
    private function recipients(User $actor, EmailCampaign $campaign): int
    {
        try {
            return $this->audience->counts($actor, $this->audience->resolve($actor, $campaign->filters), $campaign->channel)['recipients'];
        } catch (ValidationException) {
            throw ValidationException::withMessages(['campaign' => self::brokenFilterReason()]);
        }
    }

    public static function brokenFilterReason(): string
    {
        return __('A filter of this campaign no longer works, for example because its tag or field was deleted.');
    }
}
