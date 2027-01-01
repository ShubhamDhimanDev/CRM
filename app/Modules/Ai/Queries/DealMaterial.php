<?php

namespace App\Modules\Ai\Queries;

use App\Modules\Activities\Models\Activity;
use App\Modules\Ai\Data\Material;
use App\Modules\Ai\Data\MaterialEntry;
use App\Modules\Communications\Actions\EmailTimeline;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;

/**
 * What the summary of a deal is written from (DES-0045): only what everybody
 * who sees the deal may read. So no private email conversations, and chats
 * only for a summary shown to people who may read them.
 */
class DealMaterial
{
    private const int TIMELINE_ENTRIES = 100;

    private const int THREADS = 20;

    public function __construct(
        private readonly MessageEntries $messages,
        private readonly MoneyFormatter $money,
        private readonly Settings $settings,
    ) {}

    public function handle(Deal $deal, bool $includesChats): Material
    {
        $timezone = $this->settings->get(RegionalSettings::class)->timezone;
        $threadIds = $this->threadsOf($deal);

        $entries = MaterialEntry::write([
            ...$this->timeline($deal),
            ...$this->messages->ofEmails($threadIds),
            ...($includesChats ? $this->messages->ofChats($this->chatsOf($deal)) : []),
        ], $timezone);

        return new Material(implode("\n\n", [
            "<deal>\n".$this->facts($deal, $timezone)."\n</deal>",
            "<history>\n".($entries === '' ? '(nothing yet)' : $entries)."\n</history>",
        ]), $threadIds);
    }

    private function facts(Deal $deal, string $timezone): string
    {
        $facts = [
            'Today' => CarbonImmutable::now($timezone)->format('l Y-m-d'),
            'Deal' => $deal->title,
            'Customer' => $deal->contact->display_name,
            'Stage' => $deal->stage->name.' ('.$deal->status->value.'), since '.$deal->stage_entered_at->setTimezone($timezone)->format('Y-m-d'),
            'Value' => $deal->value === null ? null : $this->money->format($deal->value),
            'Priority' => $deal->priority->value,
            'Handled by' => $deal->owner->name ?? 'nobody yet',
            'Created' => $deal->created_at?->setTimezone($timezone)->format('Y-m-d'),
            'Why it was lost' => $deal->lostReason?->label,
        ];

        return implode("\n", array_map(
            fn (string $name, string $value): string => "{$name}: {$value}",
            array_keys(array_filter($facts, is_string(...))),
            array_filter($facts, is_string(...)),
        ));
    }

    /**
     * Without the entries that only say that there was an email.
     *
     * @return list<MaterialEntry>
     */
    private function timeline(Deal $deal): array
    {
        return array_values(Activity::query()
            ->with('actor:id,name')
            ->where('context_type', Deal::ALIAS)
            ->where('context_id', $deal->id)
            ->whereNot(fn ($query) => $query
                ->where('subject_type', Email::ALIAS)
                ->whereIn('type', [EmailTimeline::RECEIVED, SendCustomerMessage::EMAIL_SENT]))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::TIMELINE_ENTRIES)
            ->get()
            ->map(fn (Activity $entry): MaterialEntry => new MaterialEntry(
                $entry->occurred_at,
                $entry->summary.($entry->actor === null ? '' : " (by {$entry->actor->name})"),
                $entry->body,
            ))
            ->all());
    }

    /**
     * @return list<int>
     */
    private function threadsOf(Deal $deal): array
    {
        return array_values(EmailThread::query()
            ->where('context_type', Deal::ALIAS)
            ->where('context_id', $deal->id)
            ->where('is_private', false)
            ->orderByDesc('last_email_at')
            ->limit(self::THREADS)
            ->get(['id'])
            ->map(fn (EmailThread $thread): int => $thread->id)
            ->all());
    }

    /**
     * @return list<int>
     */
    private function chatsOf(Deal $deal): array
    {
        return array_values(Chat::query()
            ->where('contact_id', $deal->contact_id)
            ->where('context_type', Deal::ALIAS)
            ->where('context_id', $deal->id)
            ->get(['id'])
            ->map(fn (Chat $chat): int => $chat->id)
            ->all());
    }
}
