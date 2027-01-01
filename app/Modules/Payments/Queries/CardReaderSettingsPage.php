<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Payments\Contracts\CardReaderGateway;
use App\Modules\Payments\Data\CardReader;
use Inertia\Inertia;
use RuntimeException;

/**
 * What the settings page of the card readers shows beside its values: the
 * connected provider and the readers registered there.
 */
class CardReaderSettingsPage
{
    public function __construct(private readonly CardReaders $cardReaders) {}

    /**
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $gateway = $this->cardReaders->gateway();

        return [
            'provider' => $gateway?->label(),
            'found' => $gateway === null ? null : Inertia::defer(fn (): array => $this->found($gateway)),
        ];
    }

    /**
     * @return array{readers: list<array{id: string, name: string, isOnline: bool|null}>, error: string|null}
     */
    private function found(CardReaderGateway $gateway): array
    {
        try {
            $readers = $gateway->readers();
        } catch (RuntimeException $exception) {
            return ['readers' => [], 'error' => $exception->getMessage()];
        }

        return [
            'readers' => array_map(fn (CardReader $reader): array => ['id' => $reader->id, 'name' => $reader->name, 'isOnline' => $reader->isOnline], $readers),
            'error' => null,
        ];
    }
}
