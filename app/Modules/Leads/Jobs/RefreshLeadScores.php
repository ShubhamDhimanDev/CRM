<?php

namespace App\Modules\Leads\Jobs;

use App\Modules\Leads\Actions\ScoreLeads;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Scores every open deal again (DES-0021 "Scoring"), after the scoring
 * settings changed and every night. Nobody is told about these: one change of
 * a rule could make hundreds of leads hot.
 */
class RefreshLeadScores implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const int CHUNK = 500;

    public int $tries = 2;

    /**
     * Below `DB_QUEUE_RETRY_AFTER`, so a slow chunk does not run twice.
     */
    public int $timeout = 80;

    public int $uniqueFor = 3600;

    public function __construct(public int $afterId = 0)
    {
        $this->onQueue(QueueName::Reports->value);
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->afterId;
    }

    /**
     * One chunk, then a job for the rest, so that no job runs long.
     */
    public function handle(ScoreLeads $scoreLeads): void
    {
        /** @var Collection<int, Deal> $deals */
        $deals = Deal::query()->where('status', DealStatus::Open)->where('id', '>', $this->afterId)->orderBy('id')->limit(self::CHUNK)->get();

        $scoreLeads->handle($deals);

        if ($deals->count() === self::CHUNK) {
            self::dispatch((int) $deals->max('id'));
        }
    }
}
