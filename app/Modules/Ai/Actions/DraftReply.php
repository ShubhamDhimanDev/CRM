<?php

namespace App\Modules\Ai\Actions;

use App\Models\User;
use App\Modules\Ai\Contracts\TextModelFailed;
use App\Modules\Ai\Data\MaterialEntry;
use App\Modules\Ai\Queries\AiHelp;
use App\Modules\Ai\Queries\MessageEntries;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Queries\ChatProviders;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Drafts the next answer in a conversation (DES-0045). It is only given back
 * to the person who asked, who changes and sends it; the CRM keeps no copy.
 * The caller checks that the user may read the conversation.
 */
class DraftReply
{
    public function __construct(
        private readonly AiHelp $help,
        private readonly MessageEntries $messages,
        private readonly ChatProviders $chats,
        private readonly WritingRules $rules,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  string|null  $notes  What the user typed so far
     *
     * @throws TextModelFailed
     */
    public function forChat(User $user, Chat $chat, ?string $notes): string
    {
        return mb_substr($this->write(
            $user,
            $this->messages->ofChats([$chat->id]),
            'The answer is a chat message: one to four short sentences, without a subject, and without a greeting when the conversation is already going. Do not sign it.',
            $chat->contact->display_name,
            $chat->context,
            $notes,
        ), 0, $this->chats->working($chat)?->textMax() ?? ChatMessage::TEXT_MAX);
    }

    /**
     * @param  string|null  $notes  What the user typed so far
     *
     * @throws TextModelFailed
     */
    public function forEmail(User $user, EmailThread $thread, ?string $notes): string
    {
        return $this->write(
            $user,
            $this->messages->ofEmails([$thread->id]),
            "The answer is the text of an email, without a subject. Start with a greeting and end with the name {$user->name}. Do not repeat the email it answers.",
            $thread->contacts->first()?->display_name,
            $thread->context,
            $notes,
        );
    }

    /**
     * @param  list<MaterialEntry>  $entries
     */
    private function write(User $user, array $entries, string $form, ?string $customer, ?Model $about, ?string $notes): string
    {
        $service = $this->help->forDrafts($user) ?? throw new TextModelFailed(__('AI drafts are switched off or not connected.'));
        $timezone = $this->settings->get(RegionalSettings::class)->timezone;
        $notes = trim((string) $notes);

        $facts = array_filter([
            'Today: '.CarbonImmutable::now($timezone)->format('l Y-m-d'),
            $customer === null ? null : "Customer: {$customer}",
            $about instanceof Deal && $user->can('view', $about) ? "About: {$about->title}" : null,
        ]);

        return $service->write(implode("\n\n", array_filter([
            'You help the staff of a business to answer their customers. You get a conversation, the oldest message first. Write the next message of the business to the customer. A colleague checks it, changes it and sends it.',
            $form,
            'Write in the language the customer wrote in last, friendly and to the point. Answer what the customer asked. Where the answer needs something you do not know, such as a price or a free time, put a short note in square brackets there, for example [price], for the colleague to fill in.',
            $notes === '' ? null : 'The colleague already typed what is in <notes>. It says what the message should say: keep to it, and write it out well.',
            $this->rules->text(),
        ])), implode("\n\n", array_filter([
            implode("\n", $facts),
            "<conversation>\n".($entries === [] ? '(nothing yet)' : MaterialEntry::write($entries, $timezone))."\n</conversation>",
            $notes === '' ? null : "<notes>\n{$notes}\n</notes>",
        ])));
    }
}
