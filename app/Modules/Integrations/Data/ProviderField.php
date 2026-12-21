<?php

namespace App\Modules\Integrations\Data;

use InvalidArgumentException;

/**
 * One value an administrator enters to connect a provider (DES-0004
 * "Connections and client-owned OAuth apps", "What the admin enters").
 *
 * Secret fields are stored in the connection's encrypted `credentials` and
 * are never sent back to the browser (only whether they are set); the
 * others are stored in its plain `settings`.
 */
final readonly class ProviderField
{
    /**
     * The longest value a field accepts.
     */
    public const int MAX_LENGTH = 4096;

    /**
     * @param  string  $key  snake_case, unique per provider, for example `secret_key`
     * @param  string  $label  Shown in the connect form, for example "Secret key"
     * @param  bool  $secret  Whether the value is a credential (encrypted, never shown again)
     * @param  bool  $required  Whether the provider cannot work without it
     * @param  string|null  $help  One sentence on where to find the value
     *
     * @throws InvalidArgumentException when the key is not snake_case
     */
    public function __construct(
        public string $key,
        public string $label,
        public bool $secret = false,
        public bool $required = true,
        public ?string $help = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $key) !== 1) {
            throw new InvalidArgumentException("Provider field key [{$key}] must be snake_case.");
        }
    }

    /**
     * The field for the frontend; carries no value.
     *
     * @return array{key: string, label: string, secret: bool, required: bool, help: string|null}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'secret' => $this->secret,
            'required' => $this->required,
            'help' => $this->help,
        ];
    }
}
