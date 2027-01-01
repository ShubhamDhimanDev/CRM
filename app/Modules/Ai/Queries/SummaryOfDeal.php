<?php

namespace App\Modules\Ai\Queries;

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Ai\Models\DealSummary;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Pipelines\Models\Deal;

/**
 * The summary on the page of a deal (DES-0045). The caller checks that the
 * user may view the deal.
 *
 * It is not shown any more once something it was written from is gone for its
 * readers: an entry of the timeline was deleted, or an email conversation was
 * made private or moved away.
 */
class SummaryOfDeal
{
    public function __construct(private readonly AiHelp $help) {}

    /**
     * Null while the user cannot ask for one and there is none.
     *
     * @return array{dealId: int, service: string|null, summary: array{text: string, writtenAt: string, hasNews: bool}|null}|null
     */
    public function panel(Deal $deal, User $user): ?array
    {
        $service = $this->help->forSummaries($user);
        $summary = $this->find($deal, $user);

        return $service === null && $summary === null ? null : [
            'dealId' => $deal->id,
            'service' => $service?->label(),
            'summary' => $summary === null ? null : [
                'text' => $summary->text,
                'writtenAt' => $summary->written_at->toIso8601String(),
                'hasNews' => $this->hasNews($summary, $deal),
            ],
        ];
    }

    /**
     * Whether a summary for this user is written from the chats too.
     */
    public function readsChats(Deal $deal, User $user): bool
    {
        return $user->can(Chat::PERMISSION) && $user->can('view', $deal->contact);
    }

    private function find(Deal $deal, User $user): ?DealSummary
    {
        $summary = DealSummary::query()->where('deal_id', $deal->id)->where('includes_chats', $this->readsChats($deal, $user))->first();

        return $summary === null || $this->isWithdrawn($summary) ? null : $summary;
    }

    private function isWithdrawn(DealSummary $summary): bool
    {
        $readable = EmailThread::query()
            ->whereKey($summary->email_thread_ids)
            ->where('context_type', Deal::ALIAS)
            ->where('context_id', $summary->deal_id)
            ->where('is_private', false)
            ->count();

        return $readable < count($summary->email_thread_ids) || Activity::onlyTrashed()
            ->where('context_type', Deal::ALIAS)
            ->where('context_id', $summary->deal_id)
            ->where('deleted_at', '>=', $summary->written_at)
            ->exists();
    }

    /**
     * Several chat messages in a row are one entry of the timeline, so the
     * chats are looked at too.
     */
    private function hasNews(DealSummary $summary, Deal $deal): bool
    {
        // `written_at` has no fractions of a second, the timeline does.
        $after = $summary->written_at->addSecond();

        return Activity::query()->where('context_type', Deal::ALIAS)->where('context_id', $deal->id)->where('updated_at', '>=', $after)->exists()
            || ($summary->includes_chats && Chat::query()
                ->where('contact_id', $deal->contact_id)
                ->where('context_type', Deal::ALIAS)
                ->where('context_id', $deal->id)
                ->where('last_message_at', '>=', $after)
                ->exists());
    }
}
