<?php

namespace App\Modules\Communications\Contracts;

use App\Models\User;
use App\Modules\Communications\Data\EmailEnvelope;
use App\Modules\Communications\Data\FetchedEmail;
use App\Modules\Communications\Data\MailboxChanges;
use App\Modules\Communications\Data\MailboxPage;
use App\Modules\Communications\Data\OutgoingEmail;
use App\Modules\Communications\Data\SentEmail;
use Carbon\CarbonImmutable;

/**
 * A service whose mailboxes users connect (DES-0012 "Application
 * structure"). An adapter is registered as a tagged service under this
 * interface (DES-0004 I1) and keeps the sign-ins; Communications never sees
 * a token, it names the user whose mailbox is meant.
 *
 * An adapter never changes or deletes anything in a mailbox.
 */
interface MailboxProvider
{
    /**
     * A stable key, such as `google_workspace`; stored on the mailbox.
     */
    public function key(): string;

    /**
     * What staff see, such as "Google Workspace".
     */
    public function label(): string;

    /**
     * Whether users can connect and use mailboxes now.
     */
    public function isAvailable(): bool;

    /**
     * Whether the user's sign-in works now.
     */
    public function isConnected(int $userId): bool;

    /**
     * Where a user signs in to connect their mailbox.
     */
    public function connectUrl(): string;

    /**
     * Forgets the user's sign-in, here and at the provider.
     */
    public function disconnect(User $actor, int $userId): void;

    /**
     * Sends an email from the user's mailbox.
     *
     * @throws MailboxFailed
     */
    public function send(int $userId, OutgoingEmail $email): SentEmail;

    /**
     * Looks for an email that `send()` may have sent.
     *
     * @param  string  $reference  `OutgoingEmail::$reference`
     *
     * @throws MailboxFailed
     */
    public function findSent(int $userId, string $reference, CarbonImmutable $since): ?SentEmail;

    /**
     * The cursor of this moment.
     *
     * @throws MailboxFailed
     */
    public function position(int $userId): string;

    /**
     * What arrived or was sent since the cursor, or null when the provider
     * no longer knows it.
     *
     * @throws MailboxFailed
     */
    public function changes(int $userId, string $cursor): ?MailboxChanges;

    /**
     * Every email since a moment, page by page, for when the cursor is lost.
     *
     * @throws MailboxFailed
     */
    public function since(int $userId, CarbonImmutable $moment, ?string $page = null): MailboxPage;

    /**
     * Who wrote to whom, without the text; null when the email is gone.
     *
     * @throws MailboxFailed
     */
    public function envelope(int $userId, string $id): ?EmailEnvelope;

    /**
     * The whole email; null when it is gone.
     *
     * @throws MailboxFailed
     */
    public function email(int $userId, string $id): ?FetchedEmail;

    /**
     * The contents of one attachment; null when it is gone.
     *
     * @param  string  $part  `EmailAttachment::$id`
     *
     * @throws MailboxFailed
     */
    public function attachment(int $userId, string $id, string $part): ?string;
}
