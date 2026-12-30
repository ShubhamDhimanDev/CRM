<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Queries\PreviewTemplate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Sends a campaign to the user who writes it, with sample values (DES-0033).
 * It is no customer message: nothing is stored, and its unsubscribe link leads
 * nowhere.
 */
class SendCampaignTest
{
    public function __construct(private readonly PreviewTemplate $previewTemplate) {}

    /**
     * @throws ValidationException keyed `subject`, `body` or `campaign`
     */
    public function handle(User $actor, EmailCampaign $campaign): void
    {
        $rendered = $this->previewTemplate->handle($actor, EmailCampaign::TEMPLATE, ChannelType::Email, $campaign->subject, $campaign->body, permission: EmailCampaign::PERMISSION);

        try {
            Mail::to($actor->email)->send(new CustomerEmail(new CustomerMessage([
                'subject' => __('[Test] :subject', ['subject' => $rendered->subject]),
                'html' => $rendered->html,
                'body' => $rendered->text,
            ])));
        } catch (TransportExceptionInterface) {
            throw ValidationException::withMessages(['campaign' => __('The mail server did not take the test email. Try again later.')]);
        }
    }
}
