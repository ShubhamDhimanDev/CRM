<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use App\Modules\Payments\Contracts\CardReaderGateway;
use App\Modules\Payments\Data\OnlinePaymentOption;
use App\Modules\Payments\Data\Settings\CardReaderSettings;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use Illuminate\Contracts\Container\Container;

/**
 * The card readers staff can take a payment with (DES-0040): those chosen in
 * the settings, while a provider for them is connected.
 */
class CardReaders
{
    public function __construct(
        private readonly Container $container,
        private readonly Settings $settings,
        private readonly OnlinePaymentOptions $onlinePayments,
    ) {}

    /**
     * The connected provider.
     */
    public function gateway(): ?CardReaderGateway
    {
        return array_find($this->all(), fn (CardReaderGateway $gateway): bool => $gateway->isAvailable());
    }

    /**
     * Also one that is switched off or disconnected.
     */
    public function find(string $key): ?CardReaderGateway
    {
        return array_find($this->all(), fn (CardReaderGateway $gateway): bool => $gateway->key() === $key);
    }

    /**
     * What can be taken for the invoice now; null when nothing can. The part
     * payments that customers may make online do not matter here.
     */
    public function option(Invoice $invoice, CardReaderGateway $gateway): ?OnlinePaymentOption
    {
        if (! in_array($invoice->status, InvoiceStates::UNPAID, true)) {
            return null;
        }

        $currency = Currency::of($invoice->currency);
        $step = $gateway->amountStep($currency);
        $minimum = $gateway->minimumAmount($currency);
        $maximum = OnlinePaymentOption::wholeSteps($invoice->balance_due->minus($this->onlinePayments->processing($invoice)), $step);

        return $maximum->isZero() || $maximum->compare($minimum) < 0
            ? null
            : new OnlinePaymentOption($gateway->key(), $gateway->label(), $minimum, $maximum, $step);
    }

    /**
     * The payment a reader is asking for now.
     */
    public function underWay(Invoice $invoice): ?PaymentCheckout
    {
        return PaymentCheckout::query()
            ->where('invoice_id', $invoice->id)
            ->whereNotNull('reader_id')
            ->whereIn('status', [CheckoutStatus::Pending, CheckoutStatus::Open])
            ->latest('id')
            ->first();
    }

    /**
     * What the invoice page needs to offer a card payment.
     *
     * @return array{readers: list<array{id: string, name: string}>, minimum: string, maximum: string}|null
     */
    public function choices(Invoice $invoice): ?array
    {
        $readers = $this->settings->get(CardReaderSettings::class)->readers;
        $gateway = $readers === [] ? null : $this->gateway();
        $option = $gateway === null ? null : $this->option($invoice, $gateway);

        return $option === null ? null : [
            'readers' => $readers,
            'minimum' => $option->minimum->storageValue(),
            'maximum' => $option->maximum->storageValue(),
        ];
    }

    /**
     * @return list<CardReaderGateway>
     */
    private function all(): array
    {
        $gateways = [];

        foreach ($this->container->tagged(CardReaderGateway::class) as $gateway) {
            if ($gateway instanceof CardReaderGateway) {
                $gateways[] = $gateway;
            }
        }

        return $gateways;
    }
}
