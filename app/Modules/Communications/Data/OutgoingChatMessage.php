<?php

namespace App\Modules\Communications\Data;

/**
 * One message to hand to a messaging app: a text, or the values for an
 * approved template. The customer is known by a phone number in E.164, by
 * the app's own id, or by both.
 */
final readonly class OutgoingChatMessage
{
    /**
     * @param  string  $reference  Comes back with every report on the message
     * @param  array{name: string, language: string, values: list<string>}|null  $template
     */
    public function __construct(
        public string $reference,
        public ?string $phone,
        public ?string $customerId,
        public ?string $text = null,
        public ?array $template = null,
    ) {}
}
