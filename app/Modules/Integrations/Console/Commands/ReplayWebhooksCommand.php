<?php

namespace App\Modules\Integrations\Console\Commands;

use App\Modules\Integrations\Actions\ReplayWebhookCall;
use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Models\WebhookCall;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Handles failed or ignored webhooks again, in bulk (DES-0004 "Replay"), for
 * example after an outage or after a module was switched back on.
 */
#[Signature('integrations:webhooks:replay
    {--provider= : Only this provider, for example stripe}
    {--status=failed : Which calls: failed or ignored}
    {--since= : Only calls received since this UTC time, for example 2026-12-20 or "2 hours ago"}')]
#[Description('Handle failed or ignored webhooks again')]
class ReplayWebhooksCommand extends Command
{
    public function handle(ReplayWebhookCall $replayWebhookCall): int
    {
        $status = WebhookStatus::tryFrom((string) $this->option('status'));

        if ($status?->isReplayable() !== true) {
            $this->components->error('The status must be failed or ignored.');

            return self::INVALID;
        }

        try {
            $since = $this->option('since') === null ? null : CarbonImmutable::parse((string) $this->option('since'), 'UTC');
        } catch (InvalidArgumentException) {
            $this->components->error('The time given with --since cannot be read.');

            return self::INVALID;
        }

        $provider = $this->option('provider');
        $queued = 0;
        $skipped = 0;

        WebhookCall::query()
            ->select('id')
            ->where('status', $status)
            ->when($provider, fn (Builder $query): Builder => $query->where('provider', $provider))
            ->when($since, fn (Builder $query): Builder => $query->where('received_at', '>=', $since))
            ->lazyById()
            ->each(function (WebhookCall $call) use ($replayWebhookCall, &$queued, &$skipped): void {
                $replayWebhookCall->handle($call) ? $queued++ : $skipped++;
            });

        $this->components->info("{$queued} webhooks queued again.");

        if ($skipped > 0) {
            $this->components->warn("{$skipped} skipped: their module is switched off or their provider is not installed.");
        }

        return self::SUCCESS;
    }
}
