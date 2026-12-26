<?php

namespace App\Modules\Integrations\Adapters\Google;

use App\Models\User;
use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Data\EmailEnvelope;
use App\Modules\Communications\Data\FetchedEmail;
use App\Modules\Communications\Data\MailboxChanges;
use App\Modules\Communications\Data\MailboxPage;
use App\Modules\Communications\Data\OutgoingEmail;
use App\Modules\Communications\Data\SentEmail;
use App\Modules\Integrations\Actions\DisconnectProvider;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Integrations\Queries\ProviderApp;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * Google Workspace mailboxes through the Gmail API (DES-0012). It reads and
 * sends; nothing in a mailbox is changed or deleted.
 *
 * Google replaces the `Message-ID` the CRM would set, so an email carries a
 * header of its own by which it is found again.
 */
class GmailMailbox implements MailboxProvider
{
    private const string MESSAGES = 'gmail/v1/users/me/messages';

    /**
     * Emails looked at per page; 40 cost at most 3,200 of the 6,000 quota
     * units a user has per minute.
     */
    private const int PAGE = 40;

    /**
     * Labels of what is not a received or sent email.
     */
    private const array IGNORED_LABELS = ['SPAM', 'TRASH', 'DRAFT', 'CHAT'];

    /**
     * Seconds for calls that carry whole emails.
     */
    private const int LONG_TIMEOUT = 30;

    private const int SEND_TIMEOUT = 60;

    public function __construct(
        private readonly GoogleApi $google,
        private readonly GmailMessage $message,
        private readonly GmailComposer $composer,
        private readonly ActiveConnection $connections,
        private readonly ProviderApp $apps,
        private readonly DisconnectProvider $disconnectProvider,
    ) {}

    public function key(): string
    {
        return GoogleApi::KEY;
    }

    public function label(): string
    {
        return GoogleApi::LABEL;
    }

    public function isAvailable(): bool
    {
        return $this->connections->isSwitchedOn(GoogleApi::KEY) && $this->apps->for(GoogleApi::KEY) !== null;
    }

    public function isConnected(int $userId): bool
    {
        return $this->connections->exists(GoogleApi::KEY, $userId);
    }

    public function connectUrl(): string
    {
        return route('integrations.oauth.redirect', ['provider' => GoogleApi::KEY], absolute: false);
    }

    public function disconnect(User $actor, int $userId): void
    {
        $connections = IntegrationConnection::query()
            ->where('provider', GoogleApi::KEY)
            ->where('user_id', $userId)
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->get();

        foreach ($connections as $connection) {
            $this->disconnectProvider->handle($actor, $connection);
        }
    }

    public function send(int $userId, OutgoingEmail $email): SentEmail
    {
        [$body, $boundary] = $this->composer->upload($email);

        $answer = $this->call(
            $userId,
            fn (PendingRequest $http): Response => $http
                ->timeout(self::SEND_TIMEOUT)
                ->withBody($body, "multipart/related; boundary={$boundary}")
                ->post('upload/'.self::MESSAGES.'/send?uploadType=multipart'),
            isSending: true,
        );

        return $this->sent($answer->json('id'), $answer->json('threadId'))
            ?? throw new MailboxFailed(__('Google did not confirm the email.'), isOutcomeUnknown: true);
    }

    public function findSent(int $userId, string $reference, CarbonImmutable $since): ?SentEmail
    {
        $found = $this->call($userId, fn (PendingRequest $http): Response => $http->get(self::MESSAGES, [
            'q' => "in:sent after:{$since->getTimestamp()}",
            'maxResults' => self::PAGE,
        ]));

        foreach ($this->ids($found->json('messages')) as $id) {
            if ($this->envelope($userId, $id)?->reference === $reference) {
                return $this->sent($id, $this->threadOf($found->json('messages'), $id));
            }
        }

        return null;
    }

    public function position(int $userId): string
    {
        return $this->text($this->call($userId, fn (PendingRequest $http): Response => $http->get('gmail/v1/users/me/profile'))->json('historyId'))
            ?? throw new MailboxFailed(__('Google did not say where the mailbox is.'), canRetry: true);
    }

    /**
     * Google keeps the list for about a week and answers 404 for an older
     * place.
     */
    public function changes(int $userId, string $cursor): ?MailboxChanges
    {
        $answer = $this->find($userId, fn (PendingRequest $http): Response => $http->get('gmail/v1/users/me/history', [
            'startHistoryId' => $cursor,
            'historyTypes' => 'messageAdded',
            'maxResults' => self::PAGE,
        ]));

        if ($answer === null) {
            return null;
        }

        $history = $answer->json('history');
        $ids = [];
        $last = null;

        foreach (is_array($history) ? $history : [] as $record) {
            $last = $this->text($record['id'] ?? null) ?? $last;

            foreach (is_array($record['messagesAdded'] ?? null) ? $record['messagesAdded'] : [] as $added) {
                $id = $this->text($added['message']['id'] ?? null);

                if ($id !== null && array_intersect(self::IGNORED_LABELS, (array) ($added['message']['labelIds'] ?? [])) === []) {
                    $ids[] = $id;
                }
            }
        }

        $hasMore = $answer->json('nextPageToken') !== null && $last !== null && $last !== $cursor;

        return new MailboxChanges(
            array_values(array_unique($ids)),
            $hasMore ? $last : $this->text($answer->json('historyId')) ?? $last ?? $cursor,
            $hasMore,
        );
    }

    public function since(int $userId, CarbonImmutable $moment, ?string $page = null): MailboxPage
    {
        $answer = $this->call($userId, fn (PendingRequest $http): Response => $http->get(self::MESSAGES, array_filter([
            'q' => "after:{$moment->getTimestamp()}",
            'maxResults' => self::PAGE,
            'pageToken' => $page,
        ], fn (int|string|null $value): bool => $value !== null)));

        return new MailboxPage($this->ids($answer->json('messages')), $this->text($answer->json('nextPageToken')));
    }

    /**
     * Only the headers are asked for; Google would send the first words of
     * the text along otherwise.
     */
    public function envelope(int $userId, string $id): ?EmailEnvelope
    {
        $answer = $this->find($userId, fn (PendingRequest $http): Response => $http->get($this->path($id), [
            'format' => 'metadata',
            'fields' => 'id,threadId,labelIds,internalDate,payload/headers',
        ]));

        return $answer === null ? null : $this->message->envelope($this->json($answer), self::IGNORED_LABELS);
    }

    public function email(int $userId, string $id): ?FetchedEmail
    {
        $answer = $this->find($userId, fn (PendingRequest $http): Response => $http->timeout(self::LONG_TIMEOUT)->get($this->path($id), [
            'format' => 'full',
            'fields' => 'id,threadId,labelIds,internalDate,payload',
        ]));

        return $answer === null ? null : $this->message->email(
            $this->json($answer),
            self::IGNORED_LABELS,
            fn (string $attachmentId): ?string => $this->download($userId, $id, $attachmentId),
        );
    }

    /**
     * Google's ids of attachments change; the number of the part does not.
     */
    public function attachment(int $userId, string $id, string $part): ?string
    {
        $answer = $this->find($userId, fn (PendingRequest $http): Response => $http->timeout(self::LONG_TIMEOUT)->get($this->path($id), [
            'format' => 'full',
            'fields' => 'payload',
        ]));

        return $answer === null ? null : $this->message->contentOf(
            $this->json($answer),
            $part,
            fn (string $attachmentId): ?string => $this->download($userId, $id, $attachmentId),
        );
    }

    private function download(int $userId, string $id, string $attachmentId): ?string
    {
        $answer = $this->find($userId, fn (PendingRequest $http): Response => $http
            ->timeout(self::LONG_TIMEOUT)
            ->get($this->path($id).'/attachments/'.rawurlencode($attachmentId)));

        return $answer === null ? null : GmailMessage::decode($answer->json('data'));
    }

    /**
     * Null when Google no longer knows it.
     *
     * @param  Closure(PendingRequest): Response  $send
     *
     * @throws MailboxFailed
     */
    private function find(int $userId, Closure $send): ?Response
    {
        try {
            return $this->google->gmail($this->connection($userId), $send);
        } catch (IntegrationRequestFailed $exception) {
            return $exception->status === 404 ? null : throw $this->failure($exception, isSending: false);
        }
    }

    /**
     * @param  Closure(PendingRequest): Response  $send
     *
     * @throws MailboxFailed
     */
    private function call(int $userId, Closure $send, bool $isSending = false): Response
    {
        try {
            return $this->google->gmail($this->connection($userId), $send);
        } catch (IntegrationRequestFailed $exception) {
            throw $this->failure($exception, $isSending);
        }
    }

    /**
     * @throws MailboxFailed
     */
    private function connection(int $userId): IntegrationConnection
    {
        return $this->connections->for(GoogleApi::KEY, $userId) ?? throw new MailboxFailed(__('The mailbox is not connected.'), canRetry: true);
    }

    /**
     * No answer to a sending, or an error of Google itself, leaves open
     * whether the email went out.
     */
    private function failure(IntegrationRequestFailed $exception, bool $isSending): MailboxFailed
    {
        if ($exception->errorCode === GoogleApi::INVALID_GRANT) {
            return new MailboxFailed(__('Google no longer accepts the sign-in. Connect the mailbox again.'));
        }

        return new MailboxFailed(
            $exception->getMessage(),
            canRetry: GoogleApi::isTemporary($exception) || $exception->isUnauthorized(),
            isOutcomeUnknown: $isSending && $exception->isOutage() && ! GoogleApi::isRateLimit($exception),
            retryAfter: $exception->retryAfter,
        );
    }

    private function path(string $id): string
    {
        return self::MESSAGES.'/'.rawurlencode($id);
    }

    /**
     * @return list<string>
     */
    private function ids(mixed $messages): array
    {
        $ids = [];

        foreach (is_array($messages) ? $messages : [] as $message) {
            $id = $this->text($message['id'] ?? null);

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private function threadOf(mixed $messages, string $id): mixed
    {
        foreach (is_array($messages) ? $messages : [] as $message) {
            if (($message['id'] ?? null) === $id) {
                return $message['threadId'] ?? null;
            }
        }

        return null;
    }

    private function sent(mixed $id, mixed $threadId): ?SentEmail
    {
        $id = $this->text($id);
        $threadId = $this->text($threadId);

        return $id === null || $threadId === null ? null : new SentEmail($id, $threadId);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(Response $answer): array
    {
        $json = $answer->json();

        return is_array($json) ? $json : [];
    }

    private function text(mixed $value): ?string
    {
        return (is_string($value) || is_int($value)) && Str::length((string) $value) > 0 ? (string) $value : null;
    }
}
