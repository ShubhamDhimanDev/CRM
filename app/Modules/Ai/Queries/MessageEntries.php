<?php

namespace App\Modules\Ai\Queries;

use App\Modules\Ai\Data\MaterialEntry;
use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use Illuminate\Database\Eloquent\Builder;

/**
 * The last emails and chat messages as the AI service reads them, without
 * addresses, phone numbers and files. What never reached the customer is left
 * out. The caller checks who may read them.
 */
class MessageEntries
{
    private const int EMAILS = 20;

    private const int CHAT_MESSAGES = 60;

    /**
     * @param  list<int>  $threadIds
     * @return list<MaterialEntry>
     */
    public function ofEmails(array $threadIds): array
    {
        $emails = $threadIds === [] ? [] : Email::query()
            ->select(['id', 'email_thread_id', 'direction', 'text', 'is_automatic', 'occurred_at'])
            ->with('thread:id,subject')
            ->whereIn('email_thread_id', $threadIds)
            ->where(fn (Builder $query): Builder => $query->whereNull('status')->orWhere('status', '!=', EmailStatus::Failed))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::EMAILS)
            ->get()
            ->all();

        return array_values(array_map(fn (Email $email): MaterialEntry => new MaterialEntry(
            $email->occurred_at,
            ($email->is_automatic ? 'Automatic email ' : 'Email ')
                .($email->direction === EmailDirection::Inbound ? 'from the customer' : 'from us')
                .' "'.$this->subject($email->thread).'"',
            $email->text ?? '(no plain text)',
        ), $emails));
    }

    /**
     * @param  list<int>  $chatIds
     * @return list<MaterialEntry>
     */
    public function ofChats(array $chatIds): array
    {
        $messages = $chatIds === [] ? [] : ChatMessage::query()
            ->select(['id', 'chat_id', 'direction', 'kind', 'text', 'occurred_at'])
            ->whereIn('chat_id', $chatIds)
            ->where(fn (Builder $query): Builder => $query->whereNull('status')->orWhere('status', '!=', ChatMessageStatus::Failed))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::CHAT_MESSAGES)
            ->get()
            ->all();

        return array_values(array_map(fn (ChatMessage $message): MaterialEntry => new MaterialEntry(
            $message->occurred_at,
            $message->direction === ChatDirection::Inbound ? 'Chat message from the customer' : 'Chat message from us',
            $message->text ?? '('.$message->kind->label().')',
        ), $messages));
    }

    private function subject(EmailThread $thread): string
    {
        return $thread->subject ?? '(no subject)';
    }
}
