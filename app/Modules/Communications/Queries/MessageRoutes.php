<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Models\Contact;

/**
 * Which texts of a template a customer gets (DES-0008 "Sending"): the email,
 * and the SMS as well when both can reach them.
 */
class MessageRoutes
{
    public function __construct(
        private readonly ActiveTemplate $activeTemplate,
        private readonly ContactReachability $reachability,
    ) {}

    /**
     * The email comes last, so it is the newest message about its record.
     *
     * @return list<MessageTemplate>
     */
    public function to(string $template, Contact $contact): array
    {
        $texts = [];

        foreach ([ChannelType::Sms, ChannelType::Email] as $channel) {
            $text = $this->reachability->addressFor($contact, $channel) === null ? null : $this->activeTemplate->find($template, $channel);

            if ($text !== null) {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    /**
     * Whether the template has any text that could be sent now.
     */
    public function hasText(string $template): bool
    {
        return $this->activeTemplate->find($template, ChannelType::Email) !== null
            || $this->activeTemplate->find($template, ChannelType::Sms) !== null;
    }
}
