<?php

namespace App\Modules\Payments\Data\Settings;

use App\Modules\Payments\Data\CardReader;
use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `payments.card_readers` (DES-0040): the readers staff may use, with
 * the names they read. None at first, so card payments are off.
 */
final class CardReaderSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int NAME_MAX = 60;

    /**
     * @param  list<array{id: string, name: string}>  $readers
     */
    public function __construct(public readonly array $readers) {}

    public static function group(): string
    {
        return 'payments.card_readers';
    }

    public static function defaults(): array
    {
        return ['readers' => []];
    }

    public static function rules(): array
    {
        return [
            'readers' => ['present', 'list', 'max:50'],
            'readers.*' => ['array:id,name'],
            'readers.*.id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/D', 'distinct'],
            'readers.*.name' => ['required', 'string', 'max:'.self::NAME_MAX],
        ];
    }

    public static function fromArray(array $values): static
    {
        $readers = [];

        foreach (self::arrayValue($values['readers'] ?? []) as $reader) {
            if (is_array($reader) && is_string($reader['id'] ?? null) && is_string($reader['name'] ?? null)) {
                $readers[] = ['id' => $reader['id'], 'name' => $reader['name']];
            }
        }

        return new self($readers);
    }

    public function toArray(): array
    {
        return ['readers' => $this->readers];
    }

    public function find(string $id): ?CardReader
    {
        $reader = array_find($this->readers, fn (array $reader): bool => $reader['id'] === $id);

        return $reader === null ? null : new CardReader($reader['id'], $reader['name']);
    }
}
