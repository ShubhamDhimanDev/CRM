<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Communications\Events\TextFromStranger;
use App\Modules\Leads\Actions\CapturePhoneLead;
use App\Modules\Leads\LeadsModule;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Makes a lead of an SMS from a number no contact has (DES-0034).
 */
class CaptureTextFromStranger implements ShouldQueueAfterCommit
{
    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly CapturePhoneLead $capturePhoneLead,
        private readonly ModuleRegistry $modules,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Default->value;
    }

    public function handle(TextFromStranger $event): void
    {
        if (! $this->modules->isEnabled(LeadsModule::key())) {
            return;
        }

        $text = $event->text;

        $this->capturePhoneLead->handle(
            "text:{$text->provider}:{$text->externalId}",
            $text->from,
            __('SMS from :phone', ['phone' => $text->from]),
            $text->receivedAt,
            $text->text === '' ? null : $text->text,
        );
    }
}
