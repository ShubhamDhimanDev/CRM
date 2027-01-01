<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\BouncedAddress;
use App\Modules\Communications\Models\CustomerMessage;

/**
 * The email a report of the email service is about (DES-0039). The address has
 * to fit as well: two installs can share an account at the service, and their
 * references are the same.
 */
class ReportedEmail
{
    /**
     * @param  string  $reference  Of `CustomerMessage::reference()`
     * @return CustomerMessage|null Null for an email of another sender, or of an erased contact
     */
    public function find(string $reference, string $address): ?CustomerMessage
    {
        if (preg_match('/^message-(\d+)$/D', $reference, $match) !== 1) {
            return null;
        }

        $message = CustomerMessage::query()->where('channel', ChannelType::Email)->find((int) $match[1]);

        return $message?->to_address !== null && BouncedAddress::normalize($message->to_address) === BouncedAddress::normalize($address) ? $message : null;
    }
}
