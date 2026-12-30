<?php

namespace App\Modules\Communications\Data;

use App\Modules\Communications\Enums\ChatMessageKind;
use Carbon\CarbonImmutable;

/**
 * A message a customer sent, in the CRM's own words (DES-0036 "Receiving").
 */
final readonly class ReceivedChatMessage
{
    /**
     * @param  string  $channel  The key of the provider
     * @param  string  $accountId  The business's own number it was sent to
     * @param  string  $id  The provider's id of the message
     * @param  string|null  $customerId  The app's own id of the customer
     * @param  string|null  $phone  In E.164; an app may leave it out
     * @param  string|null  $profileName  What the customer calls themself
     * @param  array{id: string, name: string|null, type: string}|null  $file  What came with it, to fetch later
     * @param  array<string, string>  $ad  The ad the customer opened the chat from: `id`, `click_id`, `headline`, `url`
     * @param  string|null  $newCustomerId  In a notice: the id the customer has from now on
     * @param  string|null  $newPhone  In a notice: the number the customer has from now on
     */
    public function __construct(
        public string $channel,
        public string $accountId,
        public string $id,
        public ChatMessageKind $kind,
        public CarbonImmutable $sentAt,
        public ?string $customerId = null,
        public ?string $phone = null,
        public ?string $profileName = null,
        public ?string $text = null,
        public ?array $file = null,
        public array $ad = [],
        public ?string $newCustomerId = null,
        public ?string $newPhone = null,
    ) {}
}
