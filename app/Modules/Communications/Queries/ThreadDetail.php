<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Access\ThreadAccess;
use App\Modules\Communications\Actions\ConnectMailbox;
use App\Modules\Communications\Data\EmailAddress;
use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;

/**
 * An opened conversation: its emails with their texts, whom an answer goes
 * to, and what the user can do with it (DES-0012). The caller checks
 * `ThreadAccess`.
 *
 * The formatted version of an email is not given here, only that there is
 * one; it is shown in its own frame (E6).
 */
class ThreadDetail
{
    public const int PAGE = 20;

    private const int MAX = 200;

    public function __construct(
        private readonly TimelineTargetRegistry $targets,
        private readonly ThreadAccess $access,
        private readonly MailboxProviders $providers,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user, EmailThread $thread, int $limit): array
    {
        $limit = max(self::PAGE, min($limit, self::MAX));
        $isOwner = $this->access->isOwner($user, $thread);
        $emails = $thread->emails()->with('sender:id,name')->orderByDesc('occurred_at')->orderByDesc('id')->limit($limit + 1)->get();
        $shown = $emails->take($limit);
        $hasFiles = $this->providers->working($thread->mailbox) !== null;
        $canAnswer = $isOwner && $hasFiles && $thread->provider_thread_id !== null && $user->can(ConnectMailbox::PERMISSION);

        return [
            'id' => $thread->id,
            'subject' => $thread->subject,
            'isPrivate' => $thread->is_private,
            'mailboxOwner' => $thread->mailbox->user->name,
            'about' => $this->link($user, $thread->context),
            'emails' => array_values($shown->reverse()->map(fn (Email $email): array => $this->email($email, $isOwner, $hasFiles))->all()),
            'hasOlder' => $emails->count() > $limit,
            'answer' => $canAnswer ? $this->answer($thread, array_values($shown->all())) : null,
            'moveTargets' => $this->moveTargets($user, $thread),
            'can' => ['setPrivate' => $isOwner],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function email(Email $email, bool $isOwner, bool $hasFiles): array
    {
        return [
            'id' => $email->id,
            'direction' => $email->direction->value,
            'from' => $email->from,
            'to' => $email->to ?? [],
            'cc' => $email->cc ?? [],
            // Whom it was sent to unseen is the sender's business.
            'bcc' => $isOwner ? $email->bcc ?? [] : [],
            'text' => $email->text,
            'hasHtml' => $email->html !== null,
            'isCut' => $email->is_cut,
            'isAutomatic' => $email->is_automatic,
            'status' => $email->status === EmailStatus::Sent ? null : $email->status?->value,
            'error' => $email->error,
            'occurredAt' => $email->occurred_at->toIso8601String(),
            'attachments' => array_map(fn (array $file): array => [
                'id' => $file['id'],
                'name' => $file['name'],
                'size' => $file['size'],
                'isAvailable' => $hasFiles || isset($file['path']),
            ], $email->attachments ?? []),
        ];
    }

    /**
     * To whoever wrote last; after an email of one's own, to the same people
     * again.
     *
     * @param  list<Email>  $emails  The last one first
     * @return array{to: list<array{address: string, name: string|null}>, others: list<array{address: string, name: string|null}>}|null
     */
    private function answer(EmailThread $thread, array $emails): ?array
    {
        $last = array_find($emails, fn (Email $email): bool => $email->direction === EmailDirection::Inbound && ! $email->is_automatic) ?? $emails[0] ?? null;

        if ($last === null) {
            return null;
        }

        $isInbound = $last->direction === EmailDirection::Inbound;
        $replyTo = EmailAddress::listFromArray($last->reply_headers['reply_to'] ?? []);
        $to = match (true) {
            ! $isInbound => EmailAddress::listFromArray($last->to),
            $replyTo !== [] => $replyTo,
            default => EmailAddress::listFromArray($last->from === null ? [] : [$last->from]),
        };
        $known = [$thread->mailbox->address, ...array_map(fn (EmailAddress $address): string => $address->normalized(), $to)];
        $others = [];

        foreach (EmailAddress::listFromArray([...($isInbound ? $last->to ?? [] : []), ...($last->cc ?? [])]) as $address) {
            if (! in_array($address->normalized(), $known, true)) {
                $known[] = $address->normalized();
                $others[] = $address;
            }
        }

        return ['to' => EmailAddress::listToArray($to), 'others' => EmailAddress::listToArray($others)];
    }

    /**
     * What the conversation can be about: the open deals of its contacts the
     * user may see, and the one it is about now.
     *
     * @return list<array{type: string, id: int, title: string}>
     */
    private function moveTargets(User $user, EmailThread $thread): array
    {
        $records = $this->targets->openRecordsOf(array_values($thread->contacts->map(fn (Contact $contact): int => $contact->id)->all()));

        if ($thread->context !== null && ! array_any($records, fn (Model $record): bool => $record->is($thread->context))) {
            array_unshift($records, $thread->context);
        }

        $targets = [];

        foreach ($records as $record) {
            $link = $this->link($user, $record);

            if ($link !== null) {
                $targets[] = ['type' => $link['type'], 'id' => $link['id'], 'title' => $link['title']];
            }
        }

        return $targets;
    }

    /**
     * @return array{type: string, id: int, title: string, url: string|null}|null
     */
    private function link(User $user, ?Model $record): ?array
    {
        $target = $record === null ? null : $this->targets->forRecord($record);
        $id = $record?->getKey();

        if ($record === null || $target === null || ! is_int($id) || ! $user->can('view', $record)) {
            return null;
        }

        return ['type' => $target->alias, 'id' => $id, 'title' => $target->titleOf($record) ?? "#{$id}", 'url' => $target->urlOf($record)];
    }
}
