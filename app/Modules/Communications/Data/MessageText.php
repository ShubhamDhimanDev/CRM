<?php

namespace App\Modules\Communications\Data;

use App\Modules\Communications\Enums\ChannelType;

/**
 * A text that is not in the template library, such as one of an email
 * sequence: an email in Markdown or an SMS, with the merge tags of its
 * template.
 */
final readonly class MessageText
{
    /**
     * @param  string  $subject  Empty for an SMS
     */
    public function __construct(
        public string $subject,
        public string $body,
        public ChannelType $channel = ChannelType::Email,
    ) {}
}
