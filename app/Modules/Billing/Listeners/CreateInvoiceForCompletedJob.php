<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\CreateInvoiceForDeal;
use App\Modules\Billing\BillingModule;
use App\Modules\Billing\Data\Settings\InvoicingSettings;
use App\Modules\Billing\Enums\InvoiceTrigger;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Events\JobCompleted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Makes the invoice of a deal when its job is done and the settings say so
 * (DES-0011 V1, V3, DES-0010 B8). A second job of the deal makes no second
 * invoice.
 */
class CreateInvoiceForCompletedJob implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly CreateInvoiceForDeal $createInvoiceForDeal,
        private readonly ModuleRegistry $modules,
        private readonly Settings $settings,
    ) {}

    public function handle(JobCompleted $event): void
    {
        if (! $this->modules->isEnabled(BillingModule::key()) || $this->settings->get(InvoicingSettings::class)->trigger !== InvoiceTrigger::JobCompleted) {
            return;
        }

        $this->createInvoiceForDeal->automatically($event->dealId, [DealStatus::Open, DealStatus::Won]);
    }
}
