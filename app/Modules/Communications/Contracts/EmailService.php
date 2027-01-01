<?php

namespace App\Modules\Communications\Contracts;

use App\Modules\Communications\Data\MessageNotDelivered;
use Symfony\Component\Mime\Email;

/**
 * A provider that sends the emails to customers and reports what becomes of
 * them (DES-0039). Integrations supplies the adapters and tags them with this
 * contract; `Queries\EmailServices` finds the one in use.
 *
 * Its reports go to `RecordMessageDelivery`, `RecordEmailBounce`,
 * `RecordSpamComplaint` and `OptOutOfMarketing`, each with the email that
 * `Queries\ReportedEmail` finds by the reference.
 */
interface EmailService
{
    /**
     * The provider's key.
     */
    public function key(): string;

    /**
     * Whether it is connected and switched on.
     */
    public function isAvailable(): bool;

    /**
     * Hands an email to one recipient to the provider.
     *
     * @param  string|null  $reference  Comes back in every report; null for an email nobody asks about
     * @param  bool  $isMarketing  Whether it is a follow-up or campaign, which many providers keep apart
     * @return string|null The provider's id of the email
     *
     * @throws MessageNotDelivered with a reason staff may read; final when another try cannot help
     */
    public function send(Email $email, ?string $reference, bool $isMarketing): ?string;

    /**
     * Asks the provider to write to an address again that it blocked after a
     * bounce. A user waits for the answer.
     *
     * @throws MessageNotDelivered with a reason staff may read, when it stays blocked
     */
    public function allowAgain(string $address): void;
}
