<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\CreateInvoiceForDeal;
use App\Modules\Billing\BillingModule;
use App\Modules\Billing\Data\Settings\InvoicingSettings;
use App\Modules\Billing\Enums\InvoiceTrigger;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Makes the invoice of a won deal when the settings say so (DES-0011 V1, V3,
 * #43). An event that arrives twice makes no second one.
 */
class CreateInvoiceForWonDeal implements ShouldQueueAfterCommit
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

    public function handle(DealWon $event): void
    {
        if (! $this->modules->isEnabled(BillingModule::key()) || $this->settings->get(InvoicingSettings::class)->trigger !== InvoiceTrigger::DealWon) {
            return;
        }

        $this->createInvoiceForDeal->automatically($event->dealId, [DealStatus::Won]);
    }
}
