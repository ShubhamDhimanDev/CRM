<?php

namespace App\Modules\Communications\Data;

/**
 * Somebody an email is from or to.
 */
final readonly class EmailAddress
{
    public function __construct(public string $address, public ?string $name = null) {}

    /**
     * As it is compared with contacts and users.
     */
    public function normalized(): string
    {
        return mb_strtolower(trim($this->address));
    }

    /**
     * @return array{address: string, name: string|null}
     */
    public function toArray(): array
    {
        return ['address' => $this->address, 'name' => $this->name];
    }

    /**
     * @param  list<self>  $addresses
     * @return list<array{address: string, name: string|null}>
     */
    public static function listToArray(array $addresses): array
    {
        return array_map(fn (self $address): array => $address->toArray(), $addresses);
    }

    /**
     * @param  array<array-key, array{address: string, name: string|null}>|null  $stored
     * @return list<self>
     */
    public static function listFromArray(?array $stored): array
    {
        return array_values(array_map(fn (array $address): self => new self($address['address'], $address['name']), $stored ?? []));
    }
}
