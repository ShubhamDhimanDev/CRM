<?php

namespace App\Modules\Accounting\Queries;

use App\Modules\Accounting\Contracts\AccountingRefused;
use App\Modules\Accounting\Contracts\AccountingSystem;
use App\Modules\Accounting\Contracts\AccountingUnavailable;
use App\Modules\Accounting\Data\Settings\AccountingSyncSettings;
use App\Modules\Accounting\Enums\SyncStatus;
use App\Modules\Accounting\Models\AccountingInvoice;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use Carbon\CarbonImmutable;
use Inertia\Inertia;

/**
 * What the settings page of the sync shows beside its values: the connected
 * organisation, what can be chosen there, and the invoices with a problem.
 */
class SyncSettingsPage
{
    private const int LISTED = 20;

    public function __construct(
        private readonly AccountingSystems $systems,
        private readonly AccountingState $state,
        private readonly Settings $settings,
        private readonly InvoicesToSync $invoicesToSync,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $system = $this->systems->connected();
        $organisation = $system?->organisation();
        $tax = $this->settings->get(TaxSettings::class);

        return [
            'connection' => $system === null || $organisation === null ? null : [
                'system' => $system->label(),
                'organisationId' => $organisation->id,
                'organisation' => $organisation->name,
            ],
            'isRunning' => $this->state->activeSystem() !== null,
            'today' => CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone)->toDateString(),
            'methods' => array_map(fn (PaymentMethod $method): array => ['value' => $method->value, 'label' => __($method->label())], PaymentMethod::cases()),
            // Archived ones too: an older invoice may still get a credit note.
            'rates' => array_map(fn (array $rate): array => ['key' => $rate['key'], 'name' => $rate['name'], 'percent' => $rate['percent']], $tax->rates),
            'overview' => $system === null ? null : $this->overview($system),
            'choices' => $system === null ? null : Inertia::defer(fn (): array => $this->choices($system)),
        ];
    }

    /**
     * @return array{salesAccounts: list<mixed>, paymentAccounts: list<mixed>, taxRates: list<mixed>, error: string|null}
     */
    private function choices(AccountingSystem $system): array
    {
        try {
            $choices = $system->choices();
        } catch (AccountingUnavailable|AccountingRefused $exception) {
            return ['salesAccounts' => [], 'paymentAccounts' => [], 'taxRates' => [], 'error' => $exception->getMessage()];
        }

        return ['salesAccounts' => $choices->salesAccounts, 'paymentAccounts' => $choices->paymentAccounts, 'taxRates' => $choices->taxRates, 'error' => null];
    }

    /**
     * @return array{synced: int, due: int, problems: int, listed: list<array{invoiceId: int, number: string|null, statusLabel: string, message: string|null}>}|null
     */
    private function overview(AccountingSystem $system): ?array
    {
        $organisation = $system->organisation();
        $from = $this->settings->get(AccountingSyncSettings::class)->sync_from;

        if ($organisation === null || $from === null) {
            return null;
        }

        $states = AccountingInvoice::query()->where('system', $system->key())->where('organisation_id', $organisation->id);
        $problems = (clone $states)->whereIn('status', [SyncStatus::Failed, SyncStatus::Attention]);

        return [
            'synced' => (clone $states)->where('status', SyncStatus::Synced)->count(),
            'due' => $this->invoicesToSync->query($system, $organisation, $from)->count(),
            'problems' => (clone $problems)->count(),
            'listed' => array_values($problems->with('invoice:id,number')->latest('checked_at')->latest('id')->limit(self::LISTED)->get()->map(fn (AccountingInvoice $state): array => [
                'invoiceId' => $state->invoice_id,
                'number' => $state->invoice->number,
                'statusLabel' => __($state->status->label()),
                'message' => $state->message,
            ])->all()),
        ];
    }
}
