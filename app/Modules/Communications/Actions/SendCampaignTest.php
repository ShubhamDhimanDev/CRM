<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Data\TextMessage;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Communications\Queries\PreviewTemplate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sends a campaign to the user who writes it, with sample values (DES-0033):
 * to their email address, or for an SMS to the phone in their profile. It is no customer message: nothing is stored, and its unsubscribe link leads
 * nowhere.
 */
class SendCampaignTest
{
    public function __construct(
        private readonly PreviewTemplate $previewTemplate,
        private readonly MessageChannels $channels,
        private readonly HandOverEmail $handOverEmail,
    ) {}

    /**
     * @throws ValidationException keyed `subject`, `body` or `campaign`
     */
    public function handle(User $actor, EmailCampaign $campaign): void
    {
        $rendered = $this->previewTemplate->handle($actor, EmailCampaign::TEMPLATE, $campaign->channel, $campaign->subject, $campaign->body, permission: EmailCampaign::PERMISSION);

        if ($campaign->channel === ChannelType::Sms) {
            $this->sendSms($actor, $rendered->text);

            return;
        }

        try {
            $this->handOverEmail->handle($actor->email, new CustomerMessage([
                'subject' => __('[Test] :subject', ['subject' => $rendered->subject]),
                'html' => $rendered->html,
                'body' => $rendered->text,
                'is_marketing' => true,
            ]));
        } catch (MessageNotDelivered $exception) {
            throw ValidationException::withMessages(['campaign' => __('The test email could not be sent. :reason', ['reason' => $exception->getMessage()])]);
        }
    }

    private function sendSms(User $actor, string $text): void
    {
        $service = $this->channels->find(ChannelType::Sms);

        if ($actor->phone === null || $service === null) {
            throw ValidationException::withMessages(['campaign' => $service === null ? StartEmailCampaign::noServiceReason() : __('Add your phone number to your profile first.')]);
        }

        try {
            $service->send(new TextMessage($actor->phone, $text, 'test-'.Str::uuid()));
        } catch (MessageNotDelivered $exception) {
            throw ValidationException::withMessages(['campaign' => $exception->getMessage()]);
        }
    }
}
