<?php

namespace App\Modules\Integrations\Data;

/**
 * Something the person who signed in can connect, such as a Facebook page.
 */
final readonly class ProviderAccount
{
    /**
     * @param  string  $id  The provider's id of it
     */
    public function __construct(public string $id, public string $name) {}

    /**
     * @return array{id: string, name: string}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}
