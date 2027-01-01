<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Models\MarketingOptOut;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Campaigns as the admin pages show them (DES-0033), the newest first,
 * with what became of their messages.
 *
 * @phpstan-type CampaignResults array{queued: int, sent: int, failed: int, skipped: int, delivered: int, bounced: int, complained: int, opened: int, unsubscribed: int}
 */
class EmailCampaigns
{
    public const int PER_PAGE = 25;

    /**
     * @return array{data: list<array{id: int, name: string, channel: string, subject: string, status: string, statusLabel: string, scheduledAt: string|null, finishedAt: string|null, results: CampaignResults}>, prev_page_url: string|null, next_page_url: string|null}
     */
    public function handle(): array
    {
        $page = EmailCampaign::query()->orderByDesc('id')->cursorPaginate(self::PER_PAGE);
        $campaigns = array_values($page->items());
        $results = $this->results(array_map(fn (EmailCampaign $campaign): int => $campaign->id, $campaigns));

        return [
            'data' => array_map(fn (EmailCampaign $campaign): array => [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'channel' => $campaign->channel->value,
                'subject' => $campaign->channel === ChannelType::Email ? $campaign->subject : Str::limit(Str::squish($campaign->body), 100),
                'status' => $campaign->status->value,
                'statusLabel' => __($campaign->status->label()),
                'scheduledAt' => $campaign->scheduled_at?->toIso8601String(),
                'finishedAt' => $campaign->finished_at?->toIso8601String(),
                'results' => $results[$campaign->id],
            ], $campaigns),
            'prev_page_url' => $page->previousPageUrl(),
            'next_page_url' => $page->nextPageUrl(),
        ];
    }

    /**
     * One campaign for its page.
     *
     * @return array{id: int, name: string, channel: string, subject: string, body: string, status: string, statusLabel: string, pauseReason: string|null, scheduledAt: string|null, startedAt: string|null, finishedAt: string|null, sentBy: string|null, results: CampaignResults, failures: list<array{reason: string, count: int}>}
     */
    public function detail(EmailCampaign $campaign): array
    {
        return [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'channel' => $campaign->channel->value,
            'subject' => $campaign->subject,
            'body' => $campaign->body,
            'status' => $campaign->status->value,
            'statusLabel' => __($campaign->status->label()),
            'pauseReason' => $campaign->pause_reason,
            'scheduledAt' => $campaign->scheduled_at?->toIso8601String(),
            'startedAt' => $campaign->started_at?->toIso8601String(),
            'finishedAt' => $campaign->finished_at?->toIso8601String(),
            'sentBy' => $campaign->sender?->name,
            'results' => $this->results([$campaign->id])[$campaign->id],
            'failures' => $campaign->status === CampaignStatus::Draft ? [] : $this->failures($campaign),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, CampaignResults>
     */
    private function results(array $ids): array
    {
        $messages = CustomerMessage::query()
            ->where('about_type', EmailCampaign::ALIAS)
            ->whereIn('about_id', $ids)
            ->groupBy('about_id', 'status')
            ->toBase()
            ->selectRaw('about_id, status, count(*) as total, count(opened_at) as opened, count(delivered_at) as delivered, count(bounced_at) as bounced, count(complained_at) as complained')
            ->get()
            ->groupBy('about_id');

        $optOuts = MarketingOptOut::query()
            ->join('customer_messages', 'customer_messages.id', '=', 'marketing_opt_outs.customer_message_id')
            ->where('customer_messages.about_type', EmailCampaign::ALIAS)
            ->whereIn('customer_messages.about_id', $ids)
            ->groupBy('customer_messages.about_id')
            ->toBase()
            ->selectRaw('customer_messages.about_id as about_id, count(*) as total')
            ->pluck('total', 'about_id');

        $results = [];

        foreach ($ids as $id) {
            $rows = $messages->get($id, collect());
            $count = fn (MessageStatus $status): int => (int) $rows->where('status', $status->value)->sum('total');

            $results[$id] = [
                'queued' => $count(MessageStatus::Queued),
                'sent' => $count(MessageStatus::Sent),
                'failed' => $count(MessageStatus::Failed),
                'skipped' => $count(MessageStatus::Skipped),
                'delivered' => (int) $rows->sum('delivered'),
                'bounced' => (int) $rows->sum('bounced'),
                'complained' => (int) $rows->sum('complained'),
                'opened' => (int) $rows->sum('opened'),
                'unsubscribed' => (int) $optOuts->get($id, 0),
            ];
        }

        return $results;
    }

    /**
     * Why messages did not arrive, without naming customers the reader may not
     * see.
     *
     * @return list<array{reason: string, count: int}>
     */
    private function failures(EmailCampaign $campaign): array
    {
        return array_values(CustomerMessage::query()
            ->where('about_type', EmailCampaign::ALIAS)
            ->where('about_id', $campaign->id)
            ->where(fn (Builder $query): Builder => $query->whereIn('status', [MessageStatus::Failed, MessageStatus::Skipped]))
            ->whereNotNull('error')
            ->groupBy('error')
            ->orderByDesc('total')
            ->limit(10)
            ->toBase()
            ->selectRaw('error, count(*) as total')
            ->get()
            ->map(fn (object $row): array => ['reason' => (string) $row->error, 'count' => (int) $row->total])
            ->all());
    }
}
