<?php

namespace App\Modules\Leads\Jobs;

use App\Modules\Leads\Contracts\AdConversionFailed;
use App\Modules\Leads\Data\Settings\ConversionSettings;
use App\Modules\Leads\Enums\AdConversionStatus;
use App\Modules\Leads\Models\AdConversionRecord;
use App\Modules\Leads\Queries\ConversionOfDeal;
use App\Modules\Leads\Queries\ConversionPlatforms;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells an ad platform one thing about a deal (DES-0036, #10). The switch and
 * the contact are looked at again: nothing goes out once the switch is off or
 * the contact was erased. Sending it twice does no harm, as the platform knows
 * it by its id.
 */
class SendAdConversion implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    private const array WAITS = [60, 600, 3600, 14400, 43200];

    public function __construct(public int $recordId)
    {
        $this->onQueue(QueueName::Integrations->value);
        $this->afterCommit();
    }

    public function handle(Settings $settings, ConversionPlatforms $platforms, ConversionOfDeal $conversionOfDeal): void
    {
        $record = AdConversionRecord::query()->with('deal.contact')->find($this->recordId);

        if ($record === null || $record->status !== AdConversionStatus::Queued) {
            return;
        }

        $conversion = $settings->get(ConversionSettings::class)->enabled
            ? $conversionOfDeal->handle($record->deal, $record->event, $record->occurred_at)
            : null;

        if ($conversion === null) {
            $record->update(['status' => AdConversionStatus::Skipped]);

            return;
        }

        $platform = $platforms->find($record->platform);

        try {
            if ($platform === null) {
                throw new AdConversionFailed(__('The ad platform is not connected.'), canRetry: true);
            }

            if (! $platform->accepts($conversion)) {
                $record->update(['status' => AdConversionStatus::Skipped]);

                return;
            }

            $platform->send($conversion);
        } catch (AdConversionFailed $exception) {
            if ($exception->canRetry && $this->attempts() < $this->tries) {
                $this->release(max($exception->retryAfter ?? 0, self::WAITS[$this->attempts() - 1]));
            } else {
                $this->fail($exception);
            }

            return;
        }

        $record->update(['status' => AdConversionStatus::Sent, 'sent_at' => now(), 'error' => null]);
    }

    /**
     * After the last try, or at once when another try cannot help.
     */
    public function failed(?Throwable $exception): void
    {
        AdConversionRecord::query()->whereKey($this->recordId)->where('status', AdConversionStatus::Queued)->update([
            'status' => AdConversionStatus::Failed,
            'error' => Str::limit($exception instanceof AdConversionFailed ? $exception->getMessage() : __('It could not be sent.'), AdConversionRecord::ERROR_MAX - 3),
        ]);
    }
}
