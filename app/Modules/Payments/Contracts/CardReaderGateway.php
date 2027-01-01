<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Data\CardReader;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Payments\Data\ReaderPaymentRequest;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use RuntimeException;

/**
 * A provider whose card readers take a payment while the customer is there
 * (DES-0040, #47). Integrations supplies the adapters and tags them with this
 * contract; `Queries\CardReaders` finds them.
 *
 * The provider knows a payment by an id, which is that of the checkout and
 * later of the payment too. Every method but the first five asks the
 * provider and throws a `RuntimeException` when there is no clear answer.
 */
interface CardReaderGateway
{
    /**
     * The provider's key, for example `stripe`; stored with its payments.
     */
    public function key(): string;

    public function label(): string;

    /**
     * Whether it is connected and switched on.
     */
    public function isAvailable(): bool;

    public function minimumAmount(Currency $currency): Money;

    /**
     * Every amount must be a multiple of this.
     */
    public function amountStep(Currency $currency): Money;

    /**
     * The readers registered at the provider that the CRM can use.
     *
     * @return list<CardReader>
     *
     * @throws RuntimeException
     */
    public function readers(): array;

    /**
     * Prepares a payment that no reader shows yet.
     *
     * @return string The provider's id of it
     *
     * @throws ReaderPaymentRefused when it surely was not prepared
     * @throws RuntimeException
     */
    public function prepare(ReaderPaymentRequest $request): string;

    /**
     * Has the reader ask for the card.
     *
     * @throws ReaderPaymentRefused with what a person can do
     * @throws RuntimeException when the reader may show it all the same
     */
    public function present(string $externalId, string $readerId): void;

    /**
     * What became of it. A payment that failed can still be paid until it is
     * cancelled.
     *
     * @return GatewayEvent|null Null while the reader waits for the card or the bank
     *
     * @throws RuntimeException
     */
    public function result(string $externalId, string $readerId): ?GatewayEvent;

    /**
     * Stops it for good, so nobody can pay it any more.
     *
     * @return bool False when it is too late, because it is paid
     *
     * @throws ReaderPaymentRefused while the bank is checking the card
     * @throws RuntimeException when it is not known whether it was stopped; try again later
     */
    public function cancel(string $externalId, string $readerId): bool;
}
